'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const {
  isAllowedOriginUrl,
  isProtectedApiUrl,
  applySessionHeaders,
  attachWindowGuards,
} = require('../src/security_guard_service');

test('applySessionHeaders chỉ gắn token cho /api/* cùng origin và xóa khỏi request ngoài', () => {
  const origin = 'http://127.0.0.1:43210';
  const token = 'secret-token-123';

  const apiHeaders = applySessionHeaders(`${origin}/api/check`, { Accept: 'application/json' }, origin, token);
  assert.equal(apiHeaders['X-Git-Gui-Desktop'], token);
  assert.equal(apiHeaders.Accept, 'application/json');

  const staticHeaders = applySessionHeaders(`${origin}/style.css`, { 'X-Git-Gui-Desktop': 'spoof' }, origin, token);
  assert.equal(staticHeaders['X-Git-Gui-Desktop'], undefined);

  const externalHeaders = applySessionHeaders(
    'https://evil.example/api/check',
    { 'x-git-gui-desktop': token, Accept: '*/*' },
    origin,
    token,
  );
  assert.equal(externalHeaders['X-Git-Gui-Desktop'], undefined);
  assert.equal(externalHeaders['x-git-gui-desktop'], undefined);
});

test('isAllowedOriginUrl và isProtectedApiUrl xử lý URL lỗi an toàn', () => {
  assert.equal(isAllowedOriginUrl('http://127.0.0.1:8123/index.php', 'http://127.0.0.1:8123'), true);
  assert.equal(isAllowedOriginUrl('https://github.com/', 'http://127.0.0.1:8123'), false);
  assert.equal(isAllowedOriginUrl('not-a-url', 'http://127.0.0.1:8123'), false);
  assert.equal(isProtectedApiUrl('http://127.0.0.1:8123/api/status?cwd=.', 'http://127.0.0.1:8123'), true);
  assert.equal(isProtectedApiUrl('http://127.0.0.1:8123/api-other', 'http://127.0.0.1:8123'), false);
});

test('attachWindowGuards chặn điều hướng ngoài origin và chỉ cho phép mở Device Login', () => {
  const listeners = new Map();
  let windowOpenHandler = null;
  const fakeWebContents = {
    on(event, fn) {
      listeners.set(event, fn);
    },
    setWindowOpenHandler(fn) {
      windowOpenHandler = fn;
    },
  };

  let deviceLoginCalls = 0;
  attachWindowGuards(fakeWebContents, 'http://127.0.0.1:9000', () => {
    deviceLoginCalls += 1;
  });

  let prevented = false;
  listeners.get('will-navigate')({ preventDefault: () => { prevented = true; } }, 'https://evil.example/');
  assert.equal(prevented, true);

  let sameOriginPrevented = false;
  listeners.get('will-navigate')({ preventDefault: () => { sameOriginPrevented = true; } }, 'http://127.0.0.1:9000/analysis/');
  assert.equal(sameOriginPrevented, false);

  assert.deepEqual(windowOpenHandler({ url: 'https://github.com/login/device' }), { action: 'deny' });
  assert.equal(deviceLoginCalls, 1);

  assert.deepEqual(windowOpenHandler({ url: 'https://github.com/evil' }), { action: 'deny' });
  assert.equal(deviceLoginCalls, 1);
});
