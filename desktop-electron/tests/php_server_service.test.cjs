'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');

const { buildPhpSpawnConfig, startPhpServer } = require('../src/php_server_service');
const { resolveRuntime } = require('../src/resolve_runtime_service');

test('buildPhpSpawnConfig đặt 2 worker trên Linux và bỏ PHP_CLI_SERVER_WORKERS trên Windows', () => {
  const runtime = {
    appDir: '/opt/git-gui/app',
    routerPath: '/opt/git-gui/app/desktop/router.php',
    publicDir: '/opt/git-gui/app/frontend/public',
    phpBinary: '/opt/git-gui/runtime/php',
    phpIni: '/opt/git-gui/runtime/php.ini',
    extensionDir: '/opt/git-gui/runtime',
    bundledGit: '/opt/git-gui/runtime/git/git',
    bundledGh: '/opt/git-gui/runtime/bin/gh',
  };

  const linuxCfg = buildPhpSpawnConfig(runtime, 40123, 'tok', 'linux', { PATH: '/usr/bin' });
  assert.equal(linuxCfg.env.PHP_CLI_SERVER_WORKERS, '2');
  assert.equal(linuxCfg.env.GIT_GUI_DESKTOP_TOKEN, 'tok');
  assert.equal(linuxCfg.env.PHP_INI_SCAN_DIR, '');
  assert.ok(linuxCfg.args.includes('127.0.0.1:40123'));

  const winCfg = buildPhpSpawnConfig(runtime, 40123, 'tok', 'win32', { PHP_CLI_SERVER_WORKERS: '4' });
  assert.equal(winCfg.env.PHP_CLI_SERVER_WORKERS, undefined);
});

test('startPhpServer khởi động PHP thật, kiểm tra /desktop-ready và chặn request thiếu token', async (t) => {
  const repoRoot = path.resolve(__dirname, '..', '..');
  const nixRuntime = path.join(repoRoot, 'dist', 'git-gui-nix', 'libexec', 'git-gui', 'runtime');
  if (!fs.existsSync(path.join(nixRuntime, 'php'))) {
    t.skip('Không có PHP runtime trong dist/git-gui-nix để chạy integration test.');
    return;
  }

  const runtime = resolveRuntime({ isPackaged: false, repoRoot });
  const server = await startPhpServer(runtime);
  try {
    const unauthorized = await new Promise((resolve, reject) => {
      http.get(`${server.origin}/api/check`, (res) => {
        res.resume();
        resolve(res.statusCode);
      }).on('error', reject);
    });
    assert.equal(unauthorized, 403);

    const authorized = await new Promise((resolve, reject) => {
      const req = http.request(
        `${server.origin}/api/check`,
        { headers: { 'X-Git-Gui-Desktop': server.token } },
        (res) => {
          let body = '';
          res.on('data', (chunk) => { body += chunk; });
          res.on('end', () => resolve({ status: res.statusCode, body: JSON.parse(body) }));
        },
      );
      req.on('error', reject);
      req.end();
    });
    assert.equal(authorized.status, 200);
    assert.equal(authorized.body.ok, true);
  } finally {
    server.stop();
  }
});
