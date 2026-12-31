'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const {
  DEVICE_LOGIN_URL,
  isDeviceLoginUrl,
  openDeviceLogin,
} = require('../src/open_device_login_service');

test('isDeviceLoginUrl chỉ chấp nhận đúng URL GitHub Device Login', () => {
  assert.equal(isDeviceLoginUrl('https://github.com/login/device'), true);
  assert.equal(isDeviceLoginUrl('https://github.com/login/device/'), true);

  const rejected = [
    '',
    'http://github.com/login/device',
    'https://github.com/login/device?redirect=https://evil.example',
    'https://github.com/login/device#frag',
    'https://github.com:444/login/device',
    'https://user@github.com/login/device',
    'https://evil.example/login/device',
    'file:///etc/passwd',
    'javascript:alert(1)',
  ];
  for (const url of rejected) {
    assert.equal(isDeviceLoginUrl(url), false, `Phải chặn URL: ${url}`);
  }
});

test('openDeviceLogin luôn truyền hằng số DEVICE_LOGIN_URL cố định', async () => {
  const opened = [];
  await openDeviceLogin(async (url) => {
    opened.push(url);
  });
  assert.deepEqual(opened, [DEVICE_LOGIN_URL]);
});
