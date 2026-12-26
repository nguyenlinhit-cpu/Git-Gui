# Bao cao dong goi Git GUI (Tauri) tren Windows

- **Ngay thuc hien:** 25/12/2026
- **Du an:** `Git-Gui-UX-UI-tr-`
- **Dau ra:** `output\git-gui-windows-x86_64\git-gui-desktop.exe` va `output\git-gui-windows-x86_64.zip` (**202.7 MB**)

## 1. Muc tieu
- Dong goi ung dung Git GUI (Tauri + PHP) chay tren Windows.
- Nhung san Portable Git (uu tien Git trong PATH neu may da co).
- Test ca 2 truong hop: co Git va gia lap may khong co Git.
- An cua so console den khi mo `git-gui-desktop.exe`.

## 2. Moi truong build
- Target: `x86_64-pc-windows-msvc`
- Rust / Cargo: `1.101.0` (yeu cau >= 1.92)
- PHP CLI: `8.5.13` (`C:\xampp\php\php.exe`)
- Composer: `2.11.4`
- Git for Windows: `2.56.0.windows.1` (layout `ucrt64`)
- Du an khong dung `package.json` / `npm install`.

## 3. Cac file da chinh sua va tao moi
- `src-tauri\Cargo.toml`: tach `x11`, `dbus` sang Linux; tach `libc` sang Unix.
- `src-tauri\src\main.rs`: tro `runtime\php\php.exe` tren Windows; them `windows_subsystem = "windows"` de an console (PE Subsystem 3 -> 2).
- `src-tauri\src\php_server.rs`: them nhanh Windows (`BCryptGenRandom`, `CREATE_NO_WINDOW`, `extension_dir`, `php.ini`, `GIT_GUI_BUNDLED_GIT`, `taskkill /T /F`).
- `src-tauri\icons\icon.ico`: tao icon 256x256 cho `tauri-build`.
- `backend\src\Git\GitLocator.php`: ho tro layout `ucrt64`/`mingw64`, tu set `GIT_EXEC_PATH`, `GIT_TEMPLATE_DIR`, `GIT_SSL_CAINFO`.
- `desktop\package-windows.ps1`: bo `--locked`, copy PHP va Portable Git bang `robocopy`, smoke test Git nhung, nen file `.zip`.

## 4. Lenh dong goi
    powershell -ExecutionPolicy Bypass -File .\desktop\package-windows.ps1

Cau truc goi `output\git-gui-windows-x86_64\`: `git-gui-desktop.exe`, `app\`, `runtime\php\`, `runtime\git\`, `LICENSE`.

## 5. Ket qua kiem thu
- **Test 1 (Co Git trong PATH):** `locate()` tra ve `git`, khong ghi de bien moi truong Git he thong.
- **Test 2 (Khong co Git trong PATH):** `locate()` chuyen sang `runtime\git\cmd\git.exe`, set du `GIT_EXEC_PATH`, `GIT_TEMPLATE_DIR`, `GIT_SSL_CAINFO`; chay `git init` va `git status` OK (`2.56.0.windows.1`).
- **Giao dien GUI:** da an cua so console den; mo thanh cong repo `C:\Users\Quang Tri\Desktop\head-of-content` (nhanh `main`, 41 tep).

## 6. Luu y & huong cai tien
- Khi gui may khac: gui nguyen `output\git-gui-windows-x86_64.zip`, giai nen toan bo (khong tach le `.exe`). May dich can WebView2 Runtime.
- Man hinh mac dinh tro vao `...\app`: khong bam `Khoi tao repo` tai day, hay bam `Chon thu muc...` de mo repo that.
- Huong cai tien: loc bot file thua trong `runtime\php` de giam dung luong zip; doi thu muc mo mac dinh; hoac tao them bo cai `setup.exe`.
