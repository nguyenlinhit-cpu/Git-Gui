'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { stageRuntime } = require('./stage_runtime.cjs');

const electronRoot = path.resolve(__dirname, '..');
const repoRoot = path.resolve(electronRoot, '..');
const pkg = require('../package.json');

function detectNixElectronDist() {
  if (process.env.ELECTRON_DIST && fs.existsSync(process.env.ELECTRON_DIST)) {
    return process.env.ELECTRON_DIST;
  }
  if (!fs.existsSync('/etc/NIXOS') || !fs.existsSync('/nix/store')) {
    return null;
  }
  const entries = fs.readdirSync('/nix/store')
    .filter((name) => name.includes('-electron-unwrapped-') && !name.endsWith('.drv'))
    .sort()
    .reverse();

  for (const entry of entries) {
    const candidate = path.join('/nix/store', entry, 'libexec', 'electron');
    if (fs.existsSync(path.join(candidate, 'electron')) && fs.existsSync(path.join(candidate, 'version'))) {
      return candidate;
    }
  }
  return null;
}

function detectNixElectronWrapper() {
  if (!fs.existsSync('/etc/NIXOS') || !fs.existsSync('/nix/store')) {
    return null;
  }
  const entries = fs.readdirSync('/nix/store')
    .filter((name) => /-electron-\d/.test(name) && !name.includes('unwrapped') && !name.endsWith('.drv'))
    .sort()
    .reverse();
  for (const entry of entries) {
    const candidate = path.join('/nix/store', entry, 'bin', 'electron');
    if (fs.existsSync(candidate)) {
      return candidate;
    }
  }
  return null;
}

function createLauncher(unpackedDir, nixWrapperPath) {
  const launcherPath = path.join(unpackedDir, 'git-gui');
  const scriptDirExpr = 'case "$0" in */*) SCRIPT_DIR=$(cd -- "${0%/*}" && pwd) ;; *) SCRIPT_DIR=$(pwd) ;; esac';
  if (nixWrapperPath) {
    const wrapperLines = fs.readFileSync(nixWrapperPath, 'utf8')
      .split('\n')
      .filter((line) => !line.startsWith('#!') && !line.startsWith('exec '));
    const script = [
      '#!/usr/bin/env bash',
      'set -euo pipefail',
      scriptDirExpr,
      ...wrapperLines,
      'exec "$SCRIPT_DIR/git-gui-electron" "$@"',
      '',
    ].join('\n');
    fs.writeFileSync(launcherPath, script, 'utf8');
  } else {
    const script = [
      '#!/usr/bin/env bash',
      'set -euo pipefail',
      scriptDirExpr,
      'exec "$SCRIPT_DIR/git-gui-electron" "$@"',
      '',
    ].join('\n');
    fs.writeFileSync(launcherPath, script, 'utf8');
  }
  fs.chmodSync(launcherPath, 0o755);
  return launcherPath;
}

function run() {
  stageRuntime();

  const builderBin = path.join(electronRoot, 'node_modules', '.bin', 'electron-builder');
  if (!fs.existsSync(builderBin)) {
    throw new Error('Chưa cài electron-builder. Hãy chạy npm install trong desktop-electron/.');
  }

  const args = ['--linux', 'dir', '--config', 'electron-builder.yml'];
  const nixDist = detectNixElectronDist();
  if (nixDist) {
    const version = fs.readFileSync(path.join(nixDist, 'version'), 'utf8').trim().replace(/^v/, '');
    console.log(`Phát hiện Electron NixOS (${version}) tại: ${nixDist}`);
    args.push(`-c.electronDist=${nixDist}`, `-c.electronVersion=${version}`);
  }

  execFileSync(builderBin, args, {
    cwd: electronRoot,
    stdio: 'inherit',
  });

  const outRoot = path.join(repoRoot, 'dist', 'electron');
  const unpackedDir = path.join(outRoot, 'linux-unpacked');
  const launcherPath = createLauncher(unpackedDir, detectNixElectronWrapper());

  const archiveName = `git-gui-electron-${pkg.version}-linux-x86_64.tar.gz`;
  const archivePath = path.join(outRoot, archiveName);
  execFileSync('tar', ['-C', outRoot, '-czf', archivePath, 'linux-unpacked'], {
    stdio: 'inherit',
  });

  console.log(`Hoàn tất đóng gói Electron Linux:`);
  console.log(`  - Thư mục chạy ngay: ${launcherPath}`);
  console.log(`  - Gói nén tar.gz:    ${archivePath}`);
}

run();
