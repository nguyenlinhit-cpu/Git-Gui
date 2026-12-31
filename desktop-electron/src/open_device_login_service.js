/**
 * Làm gì: Chỉ mở đúng trang GitHub dùng để người dùng xác nhận đăng nhập.
 */
'use strict';

const DEVICE_LOGIN_URL = 'https://github.com/login/device';

/**
 * Làm gì: Kiểm tra địa chỉ có đúng trang xác nhận đăng nhập GitHub được cho phép không.
 * Cách làm:
 * 1. Thử đọc địa chỉ được cung cấp.
 * 2. Chỉ chấp nhận đúng địa chỉ cố định, từ chối cả địa chỉ lỗi hoặc gần giống.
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
 * Làm gì: Nhờ trình duyệt của máy mở đúng trang xác nhận đăng nhập GitHub.
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Nhờ trình duyệt của máy mở đúng trang xác nhận đăng nhập GitHub.
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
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
