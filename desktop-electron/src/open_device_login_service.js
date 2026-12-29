'use strict';

const DEVICE_LOGIN_URL = 'https://github.com/login/device';

/**
 * Chỉ chấp nhận đúng trang xác nhận GitHub Device Flow (không query, hash, port hay userinfo lạ).
 */
function isDeviceLoginUrl(rawUrl) {
  if (typeof rawUrl !== 'string' || rawUrl.trim() === '') {
    return false;
  }
  try {
    const parsed = new URL(rawUrl);
    if (parsed.protocol !== 'https:' || parsed.hostname !== 'github.com') {
      return false;
    }
    if (parsed.port !== '' || parsed.username !== '' || parsed.password !== '') {
      return false;
    }
    if (parsed.search !== '' || parsed.hash !== '') {
      return false;
    }
    return parsed.pathname === '/login/device' || parsed.pathname === '/login/device/';
  } catch {
    return false;
  }
}

/**
 * Luôn mở hằng số DEVICE_LOGIN_URL cố định thay vì truyền URL tùy ý từ renderer.
 */
async function openDeviceLogin(openExternal) {
  if (typeof openExternal !== 'function') {
    throw new Error('Thiếu hàm mở trình duyệt hệ thống.');
  }
  await openExternal(DEVICE_LOGIN_URL);
}

module.exports = {
  DEVICE_LOGIN_URL,
  isDeviceLoginUrl,
  openDeviceLogin,
};
