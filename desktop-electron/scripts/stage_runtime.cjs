'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const electronRoot = path.resolve(__dirname, '..');
const repoRoot = path.resolve(electronRoot, '..');
const nixRuntimeDir = path.join(repoRoot, 'dist', 'git-gui-nix', 'libexec', 'git-gui', 'runtime');
const nixVendorDir = path.join(repoRoot, 'dist', 'git-gui-nix', 'libexec', 'git-gui', 'app', 'vendor');

function which(binary) {
  const dirs = String(process.env.PATH || '').split(path.delimiter).filter(Boolean);
  for (const dir of dirs) {
    const candidate = path.join(dir, binary);
    if (fs.existsSync(candidate)) {
      return candidate;
    }
  }
  return null;
}

function copyExecutable(src, dest) {
  fs.mkdirSync(path.dirname(dest), { recursive: true });
  const realSrc = fs.realpathSync(src);
  fs.copyFileSync(realSrc, dest);
  fs.chmodSync(dest, 0o755);
}

function copyTree(src, dest) {
  fs.mkdirSync(path.dirname(dest), { recursive: true });
  fs.cpSync(src, dest, { recursive: true, dereference: true });
}

function makeWritableRecursive(targetPath) {
  const stat = fs.lstatSync(targetPath);
  if (stat.isSymbolicLink()) return;
  fs.chmodSync(targetPath, stat.mode | 0o200);
  if (stat.isDirectory()) {
    for (const entry of fs.readdirSync(targetPath)) {
      makeWritableRecursive(path.join(targetPath, entry));
    }
  }
}

function stageApp(appStage) {
  const copies = [
    ['backend/src', 'backend/src'],
    ['backend/config', 'backend/config'],
    ['backend/router.php', 'backend/router.php'],
    ['frontend/public', 'frontend/public'],
    ['frontend/views', 'frontend/views'],
    ['desktop/router.php', 'desktop/router.php'],
    ['composer.json', 'composer.json'],
    ['composer.lock', 'composer.lock'],
    ['LICENSE', 'LICENSE'],
  ];

  for (const [relSrc, relDest] of copies) {
    copyTree(path.join(repoRoot, relSrc), path.join(appStage, relDest));
  }

  const composerBin = which('composer');
  if (composerBin) {
    execFileSync(
      composerBin,
      ['install', `--working-dir=${appStage}`, '--no-dev', '--no-interaction', '--no-progress', '--optimize-autoloader'],
      { stdio: 'inherit' },
    );
    return;
  }

  if (fs.existsSync(path.join(nixVendorDir, 'autoload.php'))) {
    copyTree(nixVendorDir, path.join(appStage, 'vendor'));
    makeWritableRecursive(path.join(appStage, 'vendor'));
    return;
  }

  const rootVendor = path.join(repoRoot, 'vendor');
  if (fs.existsSync(path.join(rootVendor, 'autoload.php'))) {
    copyTree(rootVendor, path.join(appStage, 'vendor'));
    return;
  }

  throw new Error('Không tìm thấy composer hoặc vendor/autoload.php để đóng gói backend PHP.');
}

function stageRuntimeFiles(runtimeStage) {
  const phpSource = process.env.PHP_EXECUTABLE
    || which('php')
    || (fs.existsSync(path.join(nixRuntimeDir, 'php')) ? path.join(nixRuntimeDir, 'php') : null);
  if (!phpSource) {
    throw new Error('Không tìm thấy PHP 8.2+. Hãy đặt PHP_EXECUTABLE hoặc cài PHP.');
  }

  const phpDest = path.join(runtimeStage, 'php');
  copyExecutable(phpSource, phpDest);
  execFileSync(phpDest, ['-n', '-r', 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'], { stdio: 'inherit' });

  const phpIniDest = path.join(runtimeStage, 'php.ini');
  const nixIni = path.join(nixRuntimeDir, 'php.ini');
  if (fs.existsSync(nixIni)) {
    fs.copyFileSync(nixIni, phpIniDest);
    fs.chmodSync(phpIniDest, 0o644);
  } else {
    fs.writeFileSync(
      phpIniDest,
      '; Runtime PHP cho Git GUI Electron\npost_max_size = 40M\nupload_max_filesize = 40M\nmemory_limit = 256M\n',
      'utf8',
    );
  }

  const gitSource = which('git')
    || (fs.existsSync(path.join(nixRuntimeDir, 'git', 'git')) ? path.join(nixRuntimeDir, 'git', 'git') : null);
  if (!gitSource) {
    throw new Error('Không tìm thấy binary git để nhúng vào runtime/git.');
  }
  const gitDest = path.join(runtimeStage, 'git', 'git');
  copyExecutable(gitSource, gitDest);

  try {
    const gitExecPath = execFileSync(gitSource, ['--exec-path'], { encoding: 'utf8' }).trim();
    const gitPrefix = path.dirname(path.dirname(gitExecPath));
    if (fs.existsSync(gitExecPath)) {
      copyTree(gitExecPath, path.join(runtimeStage, 'git', 'libexec', 'git-core'));
      makeWritableRecursive(path.join(runtimeStage, 'git', 'libexec', 'git-core'));
    }
    const shareGitCore = path.join(gitPrefix, 'share', 'git-core');
    if (fs.existsSync(shareGitCore)) {
      copyTree(shareGitCore, path.join(runtimeStage, 'git', 'share', 'git-core'));
      makeWritableRecursive(path.join(runtimeStage, 'git', 'share', 'git-core'));
    }
  } catch (error) {
    console.warn('Cảnh báo: không chép được git-core/templates bổ sung:', error.message);
  }

  const optionalTools = [
    ['gh', path.join(nixRuntimeDir, 'bin', 'gh')],
    ['zenity', path.join(nixRuntimeDir, 'bin', 'zenity')],
  ];
  for (const [name, fallback] of optionalTools) {
    const found = which(name) || (fs.existsSync(fallback) ? fallback : null);
    if (found) {
      copyExecutable(found, path.join(runtimeStage, 'bin', name));
    }
  }

  return { phpDest, phpIniDest };
}

function stageRuntime() {
  const stageRoot = path.join(electronRoot, 'stage');
  const appStage = path.join(stageRoot, 'app');
  const runtimeStage = path.join(stageRoot, 'runtime');

  fs.rmSync(stageRoot, { recursive: true, force: true });
  fs.mkdirSync(appStage, { recursive: true });
  fs.mkdirSync(runtimeStage, { recursive: true });

  stageApp(appStage);
  const { phpDest, phpIniDest } = stageRuntimeFiles(runtimeStage);

  execFileSync(
    phpDest,
    [
      '-d', `extension_dir=${runtimeStage}`,
      '-c', phpIniDest,
      '-r',
      'require $argv[1]; if (!function_exists("filter_var") || !extension_loaded("curl")) exit(1);',
      '--',
      path.join(appStage, 'vendor', 'autoload.php'),
    ],
    {
      env: { ...process.env, PHP_INI_SCAN_DIR: '' },
      stdio: 'inherit',
    },
  );

  console.log(`Đã chuẩn bị stage app & runtime tại: ${stageRoot}`);
  return { stageRoot, appStage, runtimeStage };
}

if (require.main === module) {
  stageRuntime();
}

module.exports = { stageRuntime };
