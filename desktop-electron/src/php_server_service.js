'use strict';

const crypto = require('node:crypto');
const http = require('node:http');
const net = require('node:net');
const { spawn, execFileSync } = require('node:child_process');

const READY_TIMEOUT_MS = 5000;
const READY_POLL_MS = 40;

/**
 * Xin hệ điều hành cấp một cổng TCP rảnh trên 127.0.0.1 rồi đóng listener tạm.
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
 * Gọi GET /desktop-ready kèm header phiên để kiểm tra PHP đã sẵn sàng chưa.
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
 * Khởi động máy chủ PHP cục bộ gắn với desktop/router.php và chờ /desktop-ready trả 204.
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
