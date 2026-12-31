/**
 * Làm gì: Chạy PHP trên một cổng riêng của máy và dừng cả nhóm tiến trình khi ứng dụng thoát.
 */
'use strict';

const crypto = require('node:crypto');
const http = require('node:http');
const net = require('node:net');
const { spawn, execFileSync } = require('node:child_process');

const READY_TIMEOUT_MS = 5000;
const READY_POLL_MS = 40;

/**
 * Làm gì: Xin một cổng còn trống chỉ dùng trong máy.
 * Cách làm:
 * 1. Nhờ hệ điều hành cấp cổng trống tại địa chỉ nội bộ.
 * 2. Đọc số cổng rồi đóng nơi giữ cổng tạm để PHP dùng sau đó.
 */
function reserveLoopbackPort() {
  return new Promise((resolve, reject) => {
    const server = net.createServer();
    server.unref();
    server.once('error', reject);
    server.listen(0, '127.0.0.1', () => {
      const address = server.address();
      const port = address && typeof address === 'object' ? address.port : 0;
      server.close((closeErr) => {
        if (closeErr) {
          reject(closeErr);
          return;
        }
        resolve(port);
      });
    });
  });
}

/**
 * Làm gì: Hỏi PHP đã sẵn sàng nhận việc cho phiên ứng dụng này chưa.
 * Cách làm:
 * 1. Gửi yêu cầu kiểm tra đến cổng nội bộ cùng mã phiên.
 * 2. Nhận biết phản hồi sẵn sàng, lỗi kết nối hoặc chờ quá lâu.
 */
function checkReady(port, token) {
  return new Promise((resolve) => {
    const req = http.request(
      {
        hostname: '127.0.0.1',
        port,
        path: '/desktop-ready',
        method: 'GET',
        headers: { 'X-Git-Gui-Desktop': token },
        timeout: 500,
      },
      (res) => {
        res.resume();
        resolve(res.statusCode === 204);
      },
    );
    req.on('error', () => resolve(false));
    req.on('timeout', () => {
      req.destroy();
      resolve(false);
    });
    req.end();
  });
}

/**
 * Làm gì: Chuẩn bị cách chạy PHP cùng giới hạn và mã phiên cần thiết.
 * Cách làm:
 * 1. Chọn công cụ, thư mục mã nguồn và cài đặt PHP riêng của gói.
 * 2. Gắn mã phiên và đường dẫn Git, gh đi kèm.
 * 3. Trên hệ hỗ trợ thì cho phép xử lý song song; Windows bỏ lựa chọn không được hỗ trợ.
 */
function buildPhpSpawnConfig(runtime, port, token, platform = process.platform, baseEnv = process.env) {
  const args = [];
  if (runtime.extensionDir && runtime.phpIni) {
    args.push('-d', `extension_dir=${runtime.extensionDir}`);
  }
  if (runtime.phpIni) {
    args.push('-c', runtime.phpIni);
  }
  args.push('-S', `127.0.0.1:${port}`, '-t', runtime.publicDir, runtime.routerPath);

  const env = {
    ...baseEnv,
    GIT_GUI_DESKTOP_TOKEN: token,
  };
  if (runtime.phpIni) {
    // Ngăn PHP nạp thêm file .ini toàn máy khi đã có php.ini đóng gói.
    env.PHP_INI_SCAN_DIR = '';
  }
  if (runtime.bundledGit) {
    env.GIT_GUI_BUNDLED_GIT = runtime.bundledGit;
  }
  if (runtime.bundledGh) {
    env.GIT_GUI_BUNDLED_GH = runtime.bundledGh;
  }
  if (platform === 'win32') {
    delete env.PHP_CLI_SERVER_WORKERS;
  } else {
    env.PHP_CLI_SERVER_WORKERS = '2';
  }

  return { args, env };
}

/**
 * Làm gì: Dừng PHP cùng các tiến trình con của nó.
 * Cách làm:
 * 1. Chọn cách dừng phù hợp với hệ điều hành.
 * 2. Dừng cả nhóm để không để lại phần xử lý chạy ngầm sau khi ứng dụng thoát.
 */
function terminateChildTree(child, platform = process.platform) {
  if (!child || !child.pid || child.exitCode !== null || child.killed) {
    return;
  }
  if (platform === 'win32') {
    try {
      execFileSync('taskkill', ['/PID', String(child.pid), '/T', '/F'], {
        stdio: 'ignore',
        windowsHide: true,
      });
    } catch {
      try {
        child.kill('SIGKILL');
      } catch {
        // Tiến trình đã thoát trước khi kill.
      }
    }
    return;
  }

  // Trên Unix, tiến trình được spawn với detached: true nên -pid là toàn bộ process group.
  try {
    process.kill(-child.pid, 'SIGKILL');
  } catch {
    try {
      child.kill('SIGKILL');
    } catch {
      // Tiến trình đã thoát trước khi kill.
    }
  }
}

/**
 * Làm gì: Chạy PHP riêng cho cửa sổ Electron và chờ đến khi sẵn sàng.
 * Cách làm:
 * 1. Xin cổng trống, tạo mã phiên và chuẩn bị cách khởi chạy.
 * 2. Chạy PHP rồi kiểm tra kết nối trong thời gian cho phép.
 * 3. Khi sẵn sàng thì cung cấp địa chỉ cùng cách dừng; nếu lỗi thì dọn tiến trình và báo lại.
 */
async function startPhpServer(runtime, options = {}) {
  const platform = options.platform || process.platform;
  const timeoutMs = options.timeoutMs || READY_TIMEOUT_MS;
  const port = options.port || await reserveLoopbackPort();
  const token = options.token || crypto.randomBytes(32).toString('hex');
  const { args, env } = buildPhpSpawnConfig(runtime, port, token, platform, options.env || process.env);

  const stderrChunks = [];
  const child = spawn(runtime.phpBinary, args, {
    cwd: runtime.appDir,
    env,
    stdio: ['ignore', 'ignore', 'pipe'],
    detached: platform !== 'win32',
    windowsHide: true,
  });

  child.stderr.on('data', (chunk) => {
    if (stderrChunks.length < 32) {
      stderrChunks.push(chunk.toString('utf8'));
    }
  });

  let spawnError = null;
  child.once('error', (err) => {
    spawnError = err;
  });

  /**
   * Làm gì: Dừng nhóm tiến trình PHP của phiên Electron hiện tại.
   */
  const stop = () => terminateChildTree(child, platform);

  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    if (spawnError) {
      stop();
      throw new Error(`Không khởi chạy được PHP (${runtime.phpBinary}): ${spawnError.message}`);
    }
    if (child.exitCode !== null) {
      const detail = stderrChunks.join('').trim();
      throw new Error(`PHP dừng sớm với mã ${child.exitCode}${detail ? `: ${detail}` : ''}`);
    }
    if (await checkReady(port, token)) {
      const origin = `http://127.0.0.1:${port}`;
      return {
        port,
        origin,
        url: `${origin}/`,
        token,
        pid: child.pid,
        stop,
      };
    }
    await new Promise((resolve) => setTimeout(resolve, READY_POLL_MS));
  }

  stop();
  const detail = stderrChunks.join('').trim();
  throw new Error(`Hết thời gian chờ máy chủ PHP sẵn sàng sau ${timeoutMs}ms${detail ? `: ${detail}` : ''}`);
}

module.exports = {
  startPhpServer,
  buildPhpSpawnConfig,
  reserveLoopbackPort,
  checkReady,
};
