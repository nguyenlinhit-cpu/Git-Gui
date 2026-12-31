/**
 * Làm gì: Đóng gói ứng dụng Electron cùng mã nguồn và công cụ đi kèm thành bản Linux.
 * Dùng đến:
 * - desktop-electron/scripts/stage_runtime.cjs: chuẩn bị mã nguồn, PHP, Git và công cụ cần dùng trước khi đóng gói Electron.
 * - desktop-electron/package.json: dùng phần hiển thị hoặc xử lý được tách riêng.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { stageRuntime } = require('./stage_runtime.cjs');

const electronRoot = path.resolve(__dirname, '..');
const repoRoot = path.resolve(electronRoot, '..');
const pkg = require('../package.json');

/**
 * Làm gì: Tìm bộ Electron có thể dùng để đóng gói trên NixOS.
 * Cách làm:
 * 1. Ưu tiên đường dẫn do người chạy cung cấp nếu có.
 * 2. Nếu đang ở NixOS thì tìm bộ Electron đã cài đủ tệp cần thiết.
 */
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

/**
 * Làm gì: Tìm lệnh mở Electron có sẵn cấu hình thư viện của NixOS.
 * Cách làm:
 * 1. Chỉ tìm khi đang dùng NixOS và có nơi chứa phần mềm Nix.
 * 2. Chọn tệp chạy Electron đã cài để lấy cấu hình môi trường phù hợp.
 */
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

/**
 * Làm gì: Tạo lệnh mở bản Electron đã đóng gói.
 * Cách làm:
 * 1. Xác định thư mục chứa bản đóng gói để lệnh chạy được sau khi giải nén.
 * 2. Nếu có cấu hình thư viện Nix thì giữ phần cần.
 * 3. Ghi lệnh mở chương trình và cấp quyền chạy.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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

/**
 * Làm gì: Tạo thư mục chạy và tệp nén phát hành Electron cho Linux.
 * Cách làm:
 * 1. Chuẩn bị mã nguồn cùng công cụ đi kèm.
 * 2. Chạy công cụ đóng gói, dùng bộ Electron có sẵn nếu tìm được.
 * 3. Tạo lệnh mở chương trình rồi nén thư mục phát hành.
 * 4. Thông báo vị trí bản chạy và tệp nén vừa tạo.
 * Dùng đến:
 * - desktop-electron/scripts/stage_runtime.cjs: chuẩn bị mã nguồn, PHP, Git và công cụ cần dùng trước khi đóng gói Electron.
 * - desktop-electron/package.json: dùng phần hiển thị hoặc xử lý được tách riêng.
 */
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
