/**
 * Làm gì: Mở cửa sổ Electron, chạy phần xử lý PHP và dọn tiến trình khi ứng dụng kết thúc.
 * Dùng đến:
 * - desktop-electron/src/resolve_runtime_service.js: tìm mã nguồn và công cụ đi kèm cho bản Electron đang phát triển hoặc đã đóng gói.
 * - desktop-electron/src/php_server_service.js: chạy PHP trên một cổng riêng của máy và dừng cả nhóm tiến trình khi ứng dụng thoát.
 * - desktop-electron/src/open_device_login_service.js: chỉ mở đúng trang GitHub dùng để người dùng xác nhận đăng nhập.
 * - desktop-electron/src/security_guard_service.js: giữ cửa sổ Electron ở đúng ứng dụng và chỉ gắn mã phiên vào yêu cầu nội bộ.
 * - backend/src/Http/Git/EnvironmentController.php: nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { app, BrowserWindow, dialog, session, shell } = require('electron');

const { resolveRuntime } = require('./resolve_runtime_service');
const { startPhpServer } = require('./php_server_service');
const { DEVICE_LOGIN_URL, openDeviceLogin } = require('./open_device_login_service');
const { attachHeaderGuard, attachWindowGuards } = require('./security_guard_service');

let phpServer = null;
let mainWindow = null;

/**
 * Làm gì: Dừng phần xử lý PHP nếu ứng dụng còn đang giữ một phiên chạy.
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Dừng phần xử lý PHP nếu ứng dụng còn đang giữ một phiên chạy.
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 */
function stopServerSafely() {
  if (phpServer) {
    const server = phpServer;
    phpServer = null;
    server.stop();
  }
}

/**
 * Làm gì: Tìm biểu tượng cửa sổ trong mã nguồn hoặc phần đi kèm bản đóng gói.
 * Cách làm:
 * 1. Chuẩn bị các vị trí có thể chứa biểu tượng.
 * 2. Chọn tệp tồn tại đầu tiên nếu tìm được.
 */
function resolveWindowIcon() {
  const candidates = [
    path.join(__dirname, '..', '..', 'src-tauri', 'icons', 'icon.png'),
    path.join(process.resourcesPath || '', 'icon.png'),
  ];
  return candidates.find((file) => fs.existsSync(file));
}

/**
 * Làm gì: Mở trang xác nhận đăng nhập GitHub bằng trình duyệt của máy.
 * Cách làm:
 * 1. Nhờ phần mở trang chỉ dùng đúng địa chỉ xác nhận được cho phép.
 * 2. Nếu không mở được trình duyệt thì hiện hướng dẫn để người dùng tự mở trang.
 * Dùng đến:
 * - desktop-electron/src/open_device_login_service.js: chỉ mở đúng trang GitHub dùng để người dùng xác nhận đăng nhập.
 */
async function handleDeviceLoginRequest() {
  try {
    await openDeviceLogin((url) => shell.openExternal(url));
  } catch (error) {
    console.error('Không mở được trình duyệt đăng nhập GitHub:', error);
    dialog.showMessageBox({
      type: 'warning',
      title: 'Git GUI',
      message: 'Không mở được trình duyệt mặc định.',
      detail: `Hãy mở ${DEVICE_LOGIN_URL} trên trình duyệt và nhập mã xác nhận đang hiển thị.`,
    }).catch(() => {});
  }
}

/**
 * Làm gì: Kiểm tra nhanh cửa sổ Electron gọi được phần xử lý PHP.
 * Cách làm:
 * 1. Gọi địa chỉ kiểm tra từ chính cửa sổ ứng dụng.
 * 2. Kiểm tra kết quả có thành công và nhận diện được Git.
 * 3. Ghi kết quả kiểm tra hoặc báo lỗi để lượt kiểm thử thất bại rõ ràng.
 * Dùng đến:
 * - backend/src/Http/Git/EnvironmentController.php: nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 */
async function runSmokeVerification(win) {
  const check = await win.webContents.executeJavaScript(`
    (async () => {
      const res = await fetch('/api/check');
      const data = await res.json();
      return {
        status: res.status,
        ok: Boolean(data && data.ok),
        version: data && data.version ? data.version : null,
        gitPath: data && data.gitPath ? data.gitPath : null,
        title: document.title,
      };
    })()
  `);
  if (!check || check.status !== 200 || !check.ok || !check.version) {
    throw new Error(`Kiểm tra /api/check thất bại trong Electron: ${JSON.stringify(check)}`);
  }
  console.log('SMOKE_OK', JSON.stringify(check));
}

/**
 * Làm gì: Chuẩn bị PHP và mở cửa sổ Electron của ứng dụng.
 * Cách làm:
 * 1. Tìm công cụ đi kèm, chạy PHP và gắn bộ bảo vệ mã phiên.
 * 2. Tạo cửa sổ với giới hạn quyền và chặn mở trang ngoài ứng dụng.
 * 3. Nạp giao diện; nếu đang kiểm thử nhanh thì kiểm tra kết nối rồi dừng phiên chạy.
 * Dùng đến:
 * - desktop-electron/src/resolve_runtime_service.js: tìm mã nguồn và công cụ đi kèm cho bản Electron đang phát triển hoặc đã đóng gói.
 * - desktop-electron/src/php_server_service.js: chạy PHP trên một cổng riêng của máy và dừng cả nhóm tiến trình khi ứng dụng thoát.
 * - desktop-electron/src/security_guard_service.js: giữ cửa sổ Electron ở đúng ứng dụng và chỉ gắn mã phiên vào yêu cầu nội bộ.
 */
async function createMainWindow() {
  const runtime = resolveRuntime({ isPackaged: app.isPackaged });
  phpServer = await startPhpServer(runtime);

  attachHeaderGuard(session.defaultSession, phpServer.origin, phpServer.token);

  const isSmoke = process.env.GIT_GUI_ELECTRON_SMOKE === '1' || process.argv.includes('--smoke-check');
  mainWindow = new BrowserWindow({
    width: 1280,
    height: 820,
    minWidth: 760,
    minHeight: 560,
    title: 'Git GUI',
    show: !isSmoke,
    autoHideMenuBar: true,
    icon: resolveWindowIcon(),
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
      webSecurity: true,
      allowRunningInsecureContent: false,
    },
  });

  attachWindowGuards(mainWindow.webContents, phpServer.origin, handleDeviceLoginRequest);

  mainWindow.on('closed', () => {
    mainWindow = null;
  });

  await mainWindow.loadURL(phpServer.url);

  if (isSmoke) {
    await runSmokeVerification(mainWindow);
    stopServerSafely();
    app.exit(0);
  }
}

app.on('before-quit', () => {
  stopServerSafely();
});

app.on('window-all-closed', () => {
  stopServerSafely();
  app.quit();
});

for (const signal of ['SIGINT', 'SIGTERM']) {
  process.on(signal, () => {
    stopServerSafely();
    app.exit(0);
  });
}

app.whenReady().then(async () => {
  try {
    await createMainWindow();
  } catch (error) {
    console.error('Lỗi khởi động Git GUI Electron:', error);
    stopServerSafely();
    if (process.env.GIT_GUI_ELECTRON_SMOKE === '1' || process.argv.includes('--smoke-check')) {
      app.exit(1);
      return;
    }
    dialog.showErrorBox('Không khởi động được Git GUI', String(error && error.message ? error.message : error));
    app.exit(1);
  }
});
