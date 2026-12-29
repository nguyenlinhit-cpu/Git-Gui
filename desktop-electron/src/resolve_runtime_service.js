'use strict';

const fs = require('node:fs');
const path = require('node:path');

/**
 * Tìm tệp thực thi trong PATH khi chạy chế độ dev chưa đóng gói runtime.
 */
function findInPath(command, envPath, platform) {
  const dirs = String(envPath || '').split(path.delimiter).filter(Boolean);
  const candidates = platform === 'win32' && !command.endsWith('.exe')
    ? [`${command}.exe`, command]
    : [command];

  for (const dir of dirs) {
    for (const name of candidates) {
      const fullPath = path.join(dir, name);
      if (fs.existsSync(fullPath)) {
        return fullPath;
      }
    }
  }
  return null;
}

/**
 * Xác định thư mục app, router, frontend và runtime PHP/Git/gh cho cả chế độ
 * đã đóng gói (resourcesPath) lẫn chế độ chạy thử từ mã nguồn.
 */
function resolveRuntime(options = {}) {
  const isPackaged = Boolean(options.isPackaged);
  const platform = options.platform || process.platform;
  const env = options.env || process.env;
  const resourcesPath = options.resourcesPath || process.resourcesPath || '';
  const electronRoot = options.electronRoot || path.resolve(__dirname, '..');
  const repoRoot = options.repoRoot || path.resolve(electronRoot, '..');

  const appDir = isPackaged
    ? path.join(resourcesPath, 'app')
    : repoRoot;

  let runtimeDir = null;
  if (isPackaged) {
    runtimeDir = path.join(resourcesPath, 'runtime');
  } else if (env.GIT_GUI_ELECTRON_RUNTIME) {
    runtimeDir = path.resolve(env.GIT_GUI_ELECTRON_RUNTIME);
  } else {
    const devCandidates = [
      path.join(electronRoot, 'stage', 'runtime'),
      path.join(repoRoot, 'dist', 'git-gui-nix', 'libexec', 'git-gui', 'runtime'),
    ];
    runtimeDir = devCandidates.find((dir) => fs.existsSync(dir)) || null;
  }

  const phpRel = platform === 'win32' ? path.join('php', 'php.exe') : 'php';
  const gitRel = platform === 'win32'
    ? path.join('git', 'cmd', 'git.exe')
    : path.join('git', 'git');
  const ghRel = platform === 'win32'
    ? path.join('gh', 'gh.exe')
    : path.join('bin', 'gh');

  const bundledPhp = runtimeDir ? path.join(runtimeDir, phpRel) : null;
  let phpBinary = null;
  if (env.PHP_EXECUTABLE && fs.existsSync(env.PHP_EXECUTABLE)) {
    phpBinary = env.PHP_EXECUTABLE;
  } else if (bundledPhp && fs.existsSync(bundledPhp)) {
    phpBinary = bundledPhp;
  } else if (!isPackaged) {
    phpBinary = findInPath('php', env.PATH, platform);
  }

  if (!phpBinary) {
    throw new Error(
      isPackaged
        ? `Không tìm thấy PHP nhúng tại ${bundledPhp || 'runtime/php'}.`
        : 'Không tìm thấy PHP. Hãy đặt PHP_EXECUTABLE, chạy npm run stage hoặc cài PHP 8.2+ vào PATH.',
    );
  }

  const routerPath = path.join(appDir, 'desktop', 'router.php');
  const publicDir = path.join(appDir, 'frontend', 'public');
  if (!fs.existsSync(routerPath) || !fs.existsSync(publicDir)) {
    throw new Error(`Thiếu mã nguồn ứng dụng PHP trong ${appDir} (cần desktop/router.php và frontend/public).`);
  }

  const phpDir = path.dirname(phpBinary);
  const candidateIni = platform === 'win32'
    ? path.join(phpDir, 'php.ini')
    : (runtimeDir ? path.join(runtimeDir, 'php.ini') : null);
  const phpIni = candidateIni && fs.existsSync(candidateIni) ? candidateIni : null;
  const extensionDir = platform === 'win32'
    ? (fs.existsSync(path.join(phpDir, 'ext')) ? path.join(phpDir, 'ext') : null)
    : (runtimeDir && fs.existsSync(runtimeDir) ? runtimeDir : null);

  const bundledGit = runtimeDir && fs.existsSync(path.join(runtimeDir, gitRel))
    ? path.join(runtimeDir, gitRel)
    : null;
  const bundledGh = runtimeDir && fs.existsSync(path.join(runtimeDir, ghRel))
    ? path.join(runtimeDir, ghRel)
    : null;

  return {
    appDir,
    runtimeDir,
    routerPath,
    publicDir,
    phpBinary,
    phpIni,
    extensionDir,
    bundledGit,
    bundledGh,
  };
}

module.exports = {
  resolveRuntime,
  findInPath,
};
