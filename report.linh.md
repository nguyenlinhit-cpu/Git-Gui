# Báo cáo: hộp thoại "Open Folder" của hệ điều hành (giống VS Code / Office)

Ngày: 2026-12-11

## Tóm tắt

Nút **"Chọn thư mục…"** cần mở hộp thoại chọn thư mục *thật* của hệ điều hành thay vì hộp thoại duyệt thư mục trên web.
Phần **backend + Docker đã xong**. Phần **frontend đã bị xoá** (trả `frontend/public/app.js` về như cũ) để làm lại sau.

> ⚠️ Hiện tại nút "Chọn thư mục…" vẫn mở hộp thoại web cũ — vì frontend chưa gọi API mới.

## Đã làm

### Backend
| File | Việc |
|---|---|
| `backend/src/Fs/NativeFolderPicker.php` (mới) | Bật hộp thoại của hệ điều hành, chờ người dùng chọn, trả về đường dẫn. Windows: hộp thoại Explorer (IFileOpenDialog qua PowerShell). macOS: `osascript choose folder`. Linux: `zenity` hoặc `kdialog`. Không có màn hình → báo lỗi "không hỗ trợ". |
| `backend/src/Http/ApiController.php` | Thêm route `/api/pick-folder` → hàm `pickFolder()`. Đường dẫn chọn được vẫn qua `PathGuard` (ngoài vùng cho phép → lỗi). |

### Docker
| File | Việc |
|---|---|
| `Dockerfile` | Cài thêm `zenity`; thêm `ENV LANG=C.UTF-8` (thiếu thì zenity thoát ngay vì tiêu đề tiếng Việt). |
| `compose.desktop.yaml` (mới) | Gắn màn hình Wayland + toàn bộ thư mục home vào container (cùng đường dẫn), đặt `HOME` = home thật (nút "Home" trong hộp thoại mới đúng). |
| `README.md` | Thêm cách chạy chế độ desktop. |

Chạy:
```
export HOST_UID=$(id -u) HOST_GID=$(id -g)
docker compose -f compose.yaml -f compose.desktop.yaml up --build -d
```
Lưu ý: cách này cho container đọc/sửa toàn bộ thư mục home. Chạy `docker compose up` thường thì không có hộp thoại hệ điều hành (API trả `unsupported`).

### Nix
`flake.nix`: thêm `pkgs.zenity` để chạy không qua Docker vẫn có hộp thoại.

## Frontend cần gọi gì

**API:** `POST /api/pick-folder`

- Header bắt buộc: `Content-Type: application/json` (thiếu → lỗi 415, do `RequestGuard`).
- Body: `{ "start": "<thư mục mở sẵn khi hiện hộp thoại>" }` — không bắt buộc; rỗng/không hợp lệ thì mở ở home.
- Request **chờ đến khi người dùng chọn xong hoặc bấm Huỷ** (không có timeout). Trong lúc đó server PHP bận, các request khác phải chờ → nên khoá nút lại.

**Kết quả trả về:**

| Trường hợp | JSON | Frontend nên làm |
|---|---|---|
| Chọn được thư mục | `{ "ok": true, "folder": "/home/linh/du-an" }` | Gán vào ô `#cwd` rồi gọi `loadCheck()` |
| Bấm Huỷ | `{ "ok": true, "folder": null }` | Không làm gì |
| Máy không có hộp thoại (Docker thường, server không màn hình) | HTTP 501, `{ "ok": false, "unsupported": true, "error": "..." }` | Mở hộp thoại web cũ: `browser.showModal()` + `browse(start)` |
| Thư mục ngoài vùng cho phép | HTTP 400, `{ "ok": false, "error": "Thư mục nằm ngoài danh sách cho phép..." }` | `showError(data.error)` |

**Các hàm có sẵn trong `frontend/public/app.js` dùng lại được:**
- `loadCheck()` — kiểm tra lại thư mục trong ô `#cwd` (giống bấm "Kiểm tra").
- `showError(message)` — hiện lỗi.
- `browse(path)` + `browser.showModal()` — hộp thoại web cũ (dùng làm dự phòng khi `unsupported`).
- Nút: `#browse-open`; ô đường dẫn: `#cwd`; thư mục hiện tại: `initButton.dataset.cwd`.

**Ví dụ gọi:**
```js
const res = await fetch('/api/pick-folder', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ start: cwdInput.value.trim() || initButton.dataset.cwd || '' }),
});
const data = await res.json();
if (data.ok) {
    if (data.folder) { cwdInput.value = data.folder; loadCheck().catch((e) => showError(e.message)); }
} else if (data.unsupported) {
    browser.showModal(); // dự phòng: hộp thoại web cũ
} else {
    showError(data.error);
}
```

## Đã kiểm tra / chưa kiểm tra
- ✅ 35 test PHPUnit cũ vẫn qua.
- ✅ API test bằng zenity giả: chọn được / Huỷ / ngoài vùng cho phép / không màn hình → `unsupported`.
- ✅ Trong Docker (niri, Wayland): hộp thoại zenity hiện lên, nút Home mở đúng `/home/linh`.
- ❌ Chưa thử thật trên Windows và macOS (hộp thoại Windows có thể bị che sau trình duyệt).
- ❌ Chưa có test tự động cho `NativeFolderPicker`.
