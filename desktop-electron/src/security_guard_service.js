/**
 * Làm gì: Giữ cửa sổ Electron ở đúng ứng dụng và chỉ gắn mã phiên vào yêu cầu nội bộ.
 * Dùng đến:
 * - desktop-electron/src/open_device_login_service.js: chỉ mở đúng trang GitHub dùng để người dùng xác nhận đăng nhập.
 */
'use strict';

const { isDeviceLoginUrl } = require('./open_device_login_service');

/**
 * Làm gì: Kiểm tra địa chỉ có thuộc đúng phần xử lý nội bộ của ứng dụng không.
 * Cách làm:
 * 1. Thử đọc địa chỉ được cung cấp.
 * 2. So phần máy và cổng với địa chỉ được phép, từ chối nếu địa chỉ không hợp lệ.
 */
function isAllowedOriginUrl(rawUrl, allowedOrigin) {
  try {
    return new URL(rawUrl).origin === allowedOrigin;
  } catch {
    return false;
  }
}

/**
 * Làm gì: Nhận biết yêu cầu nội bộ cần gắn mã phiên.
 * Cách làm:
 * 1. Đọc địa chỉ và kiểm tra thuộc đúng phần xử lý của ứng dụng.
 * 2. Chỉ nhận các đường dẫn bắt đầu bằng nhóm địa chỉ gọi nội bộ.
 */
function isProtectedApiUrl(rawUrl, allowedOrigin) {
  try {
    const parsed = new URL(rawUrl);
    return parsed.origin === allowedOrigin && parsed.pathname.startsWith('/api/');
  } catch {
    return false;
  }
}

/**
 * Làm gì: Gắn mã phiên cho yêu cầu nội bộ và không để mã đi ra ngoài.
 * Cách làm:
 * 1. Sao chép thông tin kèm yêu cầu và bỏ mã phiên cũ nếu có.
 * 2. Chỉ thêm mã phiên hiện tại khi nơi nhận thuộc đúng ứng dụng.
 */
function applySessionHeaders(rawUrl, requestHeaders, allowedOrigin, token) {
  const nextHeaders = { ...(requestHeaders || {}) };
  for (const key of Object.keys(nextHeaders)) {
    if (key.toLowerCase() === 'x-git-gui-desktop') {
      delete nextHeaders[key];
    }
  }
  if (isProtectedApiUrl(rawUrl, allowedOrigin)) {
    nextHeaders['X-Git-Gui-Desktop'] = token;
  }
  return nextHeaders;
}

/**
 * Làm gì: Bảo vệ mã phiên ở tầng kết nối của Electron.
 * Cách làm:
 * 1. Theo dõi thông tin trước khi mỗi yêu cầu được gửi đi.
 * 2. Nhờ phần kiểm tra địa chỉ giữ hoặc bỏ mã phiên cho đúng nơi nhận.
 */
function attachHeaderGuard(sessionObj, allowedOrigin, token) {
  sessionObj.webRequest.onBeforeSendHeaders({ urls: ['<all_urls>'] }, (details, callback) => {
    callback({
      requestHeaders: applySessionHeaders(details.url, details.requestHeaders, allowedOrigin, token),
    });
  });
}

/**
 * Làm gì: Giữ cửa sổ ở trong ứng dụng và chỉ cho mở trang xác nhận GitHub.
 * Cách làm:
 * 1. Chặn điều hướng hoặc chuyển sang nơi ngoài địa chỉ nội bộ.
 * 2. Từ chối tạo cửa sổ phụ.
 * 3. Nếu đúng trang xác nhận GitHub thì nhờ trình duyệt của máy mở trang đó.
 * Dùng đến:
 * - desktop-electron/src/open_device_login_service.js: chỉ mở đúng trang GitHub dùng để người dùng xác nhận đăng nhập.
 */
function attachWindowGuards(webContents, allowedOrigin, onDeviceLogin) {
  webContents.on('will-navigate', (event, targetUrl) => {
    if (!isAllowedOriginUrl(targetUrl, allowedOrigin)) {
      event.preventDefault();
    }
  });

  webContents.on('will-redirect', (event, targetUrl) => {
    if (!isAllowedOriginUrl(targetUrl, allowedOrigin)) {
      event.preventDefault();
    }
  });

  webContents.setWindowOpenHandler(({ url }) => {
    if (isDeviceLoginUrl(url) && typeof onDeviceLogin === 'function') {
      onDeviceLogin();
    }
    return { action: 'deny' };
  });
}

module.exports = {
  isAllowedOriginUrl,
  isProtectedApiUrl,
  applySessionHeaders,
  attachHeaderGuard,
  attachWindowGuards,
};
