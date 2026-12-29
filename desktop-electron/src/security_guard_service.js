'use strict';

const { isDeviceLoginUrl } = require('./open_device_login_service');

function isAllowedOriginUrl(rawUrl, allowedOrigin) {
  try {
    return new URL(rawUrl).origin === allowedOrigin;
  } catch {
    return false;
  }
}

function isProtectedApiUrl(rawUrl, allowedOrigin) {
  try {
    const parsed = new URL(rawUrl);
    return parsed.origin === allowedOrigin && parsed.pathname.startsWith('/api/');
  } catch {
    return false;
  }
}

/**
 * Chỉ gắn X-Git-Gui-Desktop cho đúng /api/* cùng origin nội bộ; xóa header này
 * khỏi mọi request đi ra ngoài để tránh rò rỉ token qua redirect hoặc tài nguyên ngoài.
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
 * Gắn bộ lọc header vào Electron session để token phiên không bao giờ phải lộ vào JS renderer.
 */
function attachHeaderGuard(sessionObj, allowedOrigin, token) {
  sessionObj.webRequest.onBeforeSendHeaders({ urls: ['<all_urls>'] }, (details, callback) => {
    callback({
      requestHeaders: applySessionHeaders(details.url, details.requestHeaders, allowedOrigin, token),
    });
  });
}

/**
 * Khóa điều hướng chỉ trong origin nội bộ và chặn mở cửa sổ phụ; chỉ chuyển đúng
 * trang GitHub Device Login cho trình duyệt hệ thống.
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
