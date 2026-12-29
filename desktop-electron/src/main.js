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

function stopServerSafely() {
  if (phpServer) {
    const server = phpServer;
    phpServer = null;
    server.stop();
  }
}

function resolveWindowIcon() {
  const candidates = [
    path.join(__dirname, '..', '..', 'src-tauri', 'icons', 'icon.png'),
    path.join(process.resourcesPath || '', 'icon.png'),
  ];
  return candidates.find((file) => fs.existsSync(file));
}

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
