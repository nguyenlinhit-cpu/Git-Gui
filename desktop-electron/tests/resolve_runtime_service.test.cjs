'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const { resolveRuntime } = require('../src/resolve_runtime_service');

function makeTempTree() {
  return fs.mkdtempSync(path.join(os.tmpdir(), 'git-gui-electron-rt-'));
}

test('resolveRuntime ưu tiên resourcesPath/app và resourcesPath/runtime khi đã đóng gói', () => {
  const root = makeTempTree();
  try {
    fs.mkdirSync(path.join(root, 'app', 'desktop'), { recursive: true });
    fs.mkdirSync(path.join(root, 'app', 'frontend', 'public'), { recursive: true });
    fs.mkdirSync(path.join(root, 'runtime', 'git'), { recursive: true });
    fs.mkdirSync(path.join(root, 'runtime', 'bin'), { recursive: true });
    fs.writeFileSync(path.join(root, 'app', 'desktop', 'router.php'), '<?php');
    fs.writeFileSync(path.join(root, 'runtime', 'php'), '#!/bin/sh\n');
    fs.writeFileSync(path.join(root, 'runtime', 'php.ini'), '; ini\n');
    fs.writeFileSync(path.join(root, 'runtime', 'git', 'git'), '#!/bin/sh\n');
    fs.writeFileSync(path.join(root, 'runtime', 'bin', 'gh'), '#!/bin/sh\n');

    const runtime = resolveRuntime({
      isPackaged: true,
      platform: 'linux',
      resourcesPath: root,
      env: {},
    });

    assert.equal(runtime.appDir, path.join(root, 'app'));
    assert.equal(runtime.phpBinary, path.join(root, 'runtime', 'php'));
    assert.equal(runtime.phpIni, path.join(root, 'runtime', 'php.ini'));
    assert.equal(runtime.bundledGit, path.join(root, 'runtime', 'git', 'git'));
    assert.equal(runtime.bundledGh, path.join(root, 'runtime', 'bin', 'gh'));
  } finally {
    fs.rmSync(root, { recursive: true, force: true });
  }
});

test('resolveRuntime báo lỗi rõ khi bản đóng gói thiếu runtime/php', () => {
  const root = makeTempTree();
  try {
    fs.mkdirSync(path.join(root, 'app', 'desktop'), { recursive: true });
    fs.mkdirSync(path.join(root, 'app', 'frontend', 'public'), { recursive: true });
    fs.writeFileSync(path.join(root, 'app', 'desktop', 'router.php'), '<?php');

    assert.throws(
      () => resolveRuntime({ isPackaged: true, platform: 'linux', resourcesPath: root, env: {} }),
      /Không tìm thấy PHP nhúng/,
    );
  } finally {
    fs.rmSync(root, { recursive: true, force: true });
  }
});

test('resolveRuntime hỗ trợ đường dẫn Windows runtime\\php\\php.exe và ext', () => {
  const root = makeTempTree();
  try {
    fs.mkdirSync(path.join(root, 'app', 'desktop'), { recursive: true });
    fs.mkdirSync(path.join(root, 'app', 'frontend', 'public'), { recursive: true });
    fs.mkdirSync(path.join(root, 'runtime', 'php', 'ext'), { recursive: true });
    fs.mkdirSync(path.join(root, 'runtime', 'git', 'cmd'), { recursive: true });
    fs.writeFileSync(path.join(root, 'app', 'desktop', 'router.php'), '<?php');
    fs.writeFileSync(path.join(root, 'runtime', 'php', 'php.exe'), 'exe');
    fs.writeFileSync(path.join(root, 'runtime', 'php', 'php.ini'), '; ini\n');
    fs.writeFileSync(path.join(root, 'runtime', 'git', 'cmd', 'git.exe'), 'exe');

    const runtime = resolveRuntime({
      isPackaged: true,
      platform: 'win32',
      resourcesPath: root,
      env: {},
    });

    assert.equal(runtime.phpBinary, path.join(root, 'runtime', 'php', 'php.exe'));
    assert.equal(runtime.extensionDir, path.join(root, 'runtime', 'php', 'ext'));
    assert.equal(runtime.bundledGit, path.join(root, 'runtime', 'git', 'cmd', 'git.exe'));
  } finally {
    fs.rmSync(root, { recursive: true, force: true });
  }
});
