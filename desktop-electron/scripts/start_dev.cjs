'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');

const electronRoot = path.resolve(__dirname, '..');

function findElectronBinary() {
  if (process.env.ELECTRON_BIN && fs.existsSync(process.env.ELECTRON_BIN)) {
    return process.env.ELECTRON_BIN;
  }
  if (fs.existsSync('/etc/NIXOS') && fs.existsSync('/nix/store')) {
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
  }
  const localBin = path.join(electronRoot, 'node_modules', '.bin', process.platform === 'win32' ? 'electron.cmd' : 'electron');
  if (fs.existsSync(localBin)) {
    return localBin;
  }
  throw new Error('Không tìm thấy Electron binary. Hãy chạy npm install trong desktop-electron/ hoặc đặt ELECTRON_BIN.');
}

const bin = findElectronBinary();
const child = spawn(bin, [electronRoot, ...process.argv.slice(2)], {
  stdio: 'inherit',
});
child.on('exit', (code, signal) => {
  if (signal) {
    process.kill(process.pid, signal);
    return;
  }
  process.exit(code ?? 0);
});
