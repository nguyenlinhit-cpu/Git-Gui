# Hướng dẫn làm Frontend — Chức năng Phân tích Codebase

Tài liệu này mô tả đầy đủ điểm gắn giao diện, quy ước thư mục và hợp đồng API backend đã hoàn thiện để phía frontend triển khai chức năng **Phân tích Codebase** (mục nằm ngay bên dưới **History**).

---

## 1. Chạy dự án cục bộ bằng XAMPP (Windows)

### Chuẩn bị (làm 1 lần)
1. Cài **XAMPP** (bản có **PHP 8.2+**) và **Git for Windows**.
2. Cài **Composer** (khi cài chọn đường dẫn PHP là `C:\xampp\php\php.exe`).
3. Mở PowerShell tại thư mục gốc dự án và cài autoload:
   ```powershell
   composer install
   ```

### Cách 1: Chạy bằng PHP tích hợp của XAMPP (khuyên dùng, không cần bật Apache)
Mở PowerShell tại thư mục gốc dự án:

```powershell
C:\xampp\php\php.exe -S localhost:8000 -t frontend/public backend/router.php
```

- Mở trình duyệt tại **`http://localhost:8000`**, bấm biểu tượng thứ 4 dưới **History** (*Phân tích Codebase*).
- Nếu cần quét repo nằm ở ổ đĩa khác (ví dụ ổ `D:\`), đặt thêm `GIT_GUI_ALLOWED_ROOTS` trước khi chạy:
  ```powershell
  $env:GIT_GUI_ALLOWED_ROOTS="D:\"
  C:\xampp\php\php.exe -S localhost:8000 -t frontend/public backend/router.php
  ```
- Nếu gửi repo lớn qua `POST /api/analysis/analyze` hoặc `/export` bị lỗi quá dung lượng, kiểm tra `post_max_size` trong `C:\xampp\php\php.ini` (nên đặt từ `32M` trở lên).

### Cách 2: Chạy qua Apache trong XAMPP Control Panel
1. Đặt thư mục dự án vào `C:\xampp\htdocs\git-gui`.
2. Mở **XAMPP Control Panel** → bấm **Start** ở dòng **Apache**.
3. Vì backend xử lý các đường dẫn `/api/...` ở gốc domain, cần cấu hình VirtualHost (trong `C:\xampp\apache\conf\extra\httpd-vhosts.conf`) trỏ `DocumentRoot` tới `C:\xampp\htdocs\git-gui\frontend\public` và rewrite mọi request `/api/...` về `backend/router.php` (hoặc dùng **Cách 1** ở trên cho nhanh, không cần sửa cấu hình Apache).

> Nếu chạy trên Linux/NixOS: `nix develop 'path:.' --command php -S localhost:8000 -t frontend/public backend/router.php` (hoặc `php -S localhost:8000 -t frontend/public backend/router.php`).

---

## 2. Quy ước thư mục & điểm gắn sẵn trong Git GUI

- **Quy ước thư mục frontend**: Đặt toàn bộ mã nguồn của chức năng phân tích phẳng trong `frontend/public/analysis/` (**không tạo thư mục con bên trong**).
- **Điểm gắn sẵn**:
  - Nút điều hướng: `button[data-side-tab="analysis"]` trong [frontend/views/workspace.php](frontend/views/workspace.php) (nằm ngay dưới nút `history`).
  - Vùng hiển thị chính: `<section id="view-analysis" class="view-pane view-pane-analysis is-hidden">` trong [frontend/views/workspace.php](frontend/views/workspace.php). Khi mở tab `analysis`, `.sidebar` và `.main-tabs` của Git GUI tự ẩn để vùng này chiếm toàn bộ chiều ngang.
  - Biến và hàm đồng bộ trong [frontend/public/app.js](frontend/public/app.js):
    - `repoCwd`: đường dẫn tuyệt đối của repo đang mở (`null` nếu chưa mở repo).
    - `syncAnalysisState()` và `switchSideTab('analysis')`: nơi kích hoạt tải/vẽ sơ đồ khi người dùng chuyển tab hoặc đổi repo.
- **Hành vi mặc định cần giữ**:
  - Khi đã có `repoCwd`: tự động gọi `GET /api/analysis/scan?dir=<repoCwd>` để phân tích repo đang mở.
  - Khi chưa mở repo (`repoCwd === null`): hiển thị thông báo yêu cầu mở repository (`#analysis-empty`, kèm nút bấm mở trình chọn thư mục `#browse-open`).
- **Lưu ý bảo mật & bản desktop (Tauri)**:
  - Mọi yêu cầu `POST` bắt buộc có header `Content-Type: application/json`.
  - Chỉ gọi API cùng origin (`http://localhost:...` hoặc `http://127.0.0.1:...`).
  - Nếu triển khai giao diện trong `<iframe>` (để tách CSS khỏi `style.css`), nên ưu tiên dùng `window.parent.fetch` khi cùng origin để tự động mang theo header phiên desktop (`X-Git-Gui-Desktop`).

---

## 3. Hợp đồng API Backend (`/api/analysis/*`)

Tất cả API trả về JSON có trường `"ok": true` khi thành công, hoặc `"ok": false, "error": "..."` khi lỗi.

### 3.1. Quét và phân tích thư mục trên máy

- **Endpoint**: `GET /api/analysis/scan?dir=<đường_dẫn_repo>` (chấp nhận `cwd` thay cho `dir`)
- **Kiểm tra quyền**: Đường dẫn đi qua `PathGuard` (chỉ quét được trong `allowed_roots`).
- **Response (`200`)**:

```json
{
  "ok": true,
  "projectName": "ten-du-an",
  "rootDir": "/duong/dan/tuyet/doi",
  "extraFolders": ["src", "src/empty"],
  "truncated": false,
  "graph": { ... }
}
```

- **Lỗi thường gặp**:
  - `400`: Thiếu tham số `dir` hoặc thư mục nằm ngoài `allowed_roots` / không tồn tại.

---

### 3.2. Lấy đồ thị dự án mẫu

- **Endpoint**: `GET /api/analysis/demo`
- **Response (`200`)**:

```json
{
  "ok": true,
  "graph": { ... }
}
```

---

### 3.3. Phân tích danh sách tệp từ trình duyệt (kéo thả / sửa mã tạm / thêm xóa tệp ảo)

- **Endpoint**: `POST /api/analysis/analyze`
- **Headers**: `Content-Type: application/json`
- **Giới hạn body**: tối đa **32 MB**.
- **Request Body**:

```json
{
  "projectName": "ten-du-an",
  "files": [
    {
      "path": "src/index.php",
      "content": "<?php require 'app.php';",
      "size": 24,
      "isBinary": false
    }
  ],
  "extraFolders": ["src/empty"]
}
```

- **Response (`200`)**:

```json
{
  "ok": true,
  "graph": { ... }
}
```

- **Lỗi thường gặp**: `400` (thiếu mảng `files` hợp lệ), `413` (vượt quá 32 MB), `415` (thiếu `Content-Type: application/json`).

---

### 3.4. Xuất sơ đồ chạy offline (HTML đơn & bộ HTML + CSS + JS)

- **Endpoint**: `POST /api/analysis/export`
- **Headers**: `Content-Type: application/json`
- **Giới hạn body**: tối đa **32 MB**.
- **Request Body**: giống hệt `POST /api/analysis/analyze`.
- **Response (`200`)**:

```json
{
  "ok": true,
  "singleHtml": "<!DOCTYPE html>...",
  "files": {
    "index.html": "<!DOCTYPE html>...",
    "styles.css": "...",
    "diagram.js": "..."
  }
}
```

> **Lưu ý khi dùng endpoint `/api/analysis/export`**:
> `backend/src/CodebaseAnalysis/BuildWebExportService.php` đọc tài nguyên phẳng từ `frontend/public/analysis/` theo danh sách:
> - CSS: `base.css`, `explorer.css`, `inspector.css`, `overlays.css`
> - JS (theo thứ tự nạp): `node_styles.js`, `compute_layout_service.js`, `step_physics_service.js`, `draw_nodes_service.js`, `render_canvas_service.js`, `render_minimap_service.js`, `constellation_graph.js`, `render_explorer_ui.js`, `render_code_viewer_ui.js`, `render_inspector_ui.js`
>
> Nếu phía frontend tổ chức tên tệp khác, cần báo lại backend cập nhật 2 hằng số `STYLE_FILES` và `VIEWER_JS_FILES` trong `BuildWebExportService.php` (hoặc tự xuất ảnh PNG/HTML trực tiếp ở frontend).

---

## 4. Cấu trúc dữ liệu `graph`

```json
{
  "projectName": "ten-du-an",
  "rootFolderId": "__root__",
  "folders": [ ... ],
  "nodes": [ ... ],
  "edges": [ ... ],
  "normalizedFiles": [
    { "path": "src/a.php", "content": "...", "size": 120, "isBinary": false }
  ],
  "stats": {
    "totalFiles": 12,
    "totalFolders": 4,
    "totalDependencies": 18,
    "totalEdges": 34,
    "totalApiNodes": 2,
    "totalApiCalls": 3,
    "totalDbTables": 2,
    "totalForeignKeys": 1,
    "langCounts": {
      "php": 5, "js": 3, "html": 1, "css": 1, "sql": 1, "db": 2, "api": 2, "other": 1
    }
  }
}
```

### 4.1. Phần tử trong `folders[]`

| Trường | Kiểu | Ý nghĩa |
|---|---|---|
| `id` | `string` | `"__root__"` hoặc `"dir:<đường_dẫn>"` (vd. `"dir:backend/src"`) |
| `name` | `string` | Tên thư mục |
| `parentId` | `string \| null` | `id` thư mục cha (`null` với gốc) |
| `depth` | `number` | Độ sâu (`0` ở gốc) |
| `childFolderIds` | `string[]` | Danh sách `id` thư mục con trực tiếp |
| `directFileIds` | `string[]` | Danh sách `id` nút trực tiếp bên trong (`file:...`, `api:...`, `db:...`) |
| `allFileIds` | `string[]` | Toàn bộ `id` tệp trong cây con |
| `totalFiles` | `number` | Tổng số mục con |
| `color` | `{ stroke, fill, label }` | Bộ màu gợi ý cho cụm thư mục |

### 4.2. Phần tử trong `nodes[]`

Mỗi nút có trường chung: `id`, `kind`, `name`, `path`, `lang`, `folderId`, `depth`, `inDegree`, `outDegree`.

Phân loại theo `kind`:
- **`"folder"`**: thêm `totalFiles`, `lang = "folder"`.
- **`"file"`**: thêm `size`, `isBinary`, `content`, `lines`, `lang` thuộc `php | js | html | css | sql | other`.
- **`"api"`**: thêm `host`, `isExternal`, `methods` (`string[]`), `endpoints` (`string[]`), `lang = "api"`.
- **`"db"`**: thêm `tableName`, `dbKind` (`"TABLE"` hoặc `"VIEW"`), `dialect` (`"MySQL"` / `"PostgreSQL"` / `"SQL"`), `columns` (`[{ name, type, isPk, fk }]`), `primaryKeys`, `foreignKeys`, `sqlFiles`, `lang = "db"`.

### 4.3. Phần tử trong `edges[]`

| `kind` | `edgeType` | Ý nghĩa |
|---|---|---|
| `"hierarchy"` | `"folder-tree"` | Nối thư mục cha → thư mục con |
| `"contain"` | `"folder-file"` | Nối thư mục → tệp/API/bảng DB trực tiếp bên trong |
| `"dependency"` | `php-include`, `php-use`, `php-redirect`, `js-import`, `js-call`, `html-form`, `css-import`, `api-call`, `sql-ddl`, `sql-query`, `db-fk`, `db-view` | Liên kết phụ thuộc `source` → `target` |

Các cạnh `kind === "dependency"` có thêm:
- `isApi`: `boolean`
- `refs`: danh sách vị trí gọi trong mã nguồn:
  ```json
  [
    {
      "line": 12,
      "raw": "./app.js",
      "edgeType": "js-import",
      "method": null,
      "endpoint": "./app.js"
    }
  ]
  ```

---

## 5. Gợi ý luồng UI & kiểm tra nhanh API

### Tính năng gợi ý cho giao diện
1. **Sơ đồ tương tác**: vẽ cụm thư mục, nút theo `kind`/`lang`, mũi tên hướng phụ thuộc (gọi đi / được gọi), hỗ trợ phóng to/thu nhỏ, kéo di chuyển, lọc theo ngôn ngữ và tìm kiếm theo tên/đường dẫn.
2. **Cây thư mục**: dựng từ `graph.folders` và `graph.nodes`, bấm vào thư mục để phóng tới cụm, bấm vào tệp/API/bảng DB để xem chi tiết.
3. **Bảng chi tiết (Inspector)**: hiện danh sách phụ thuộc đi/đến, mã nguồn (đánh dấu dòng theo `edge.refs[].line`), thông tin cột/khóa cho nút `db` và danh sách endpoint cho nút `api`.

### Kiểm tra nhanh backend (Windows PowerShell / XAMPP)

```powershell
# Kiểm tra dữ liệu mẫu
Invoke-RestMethod "http://localhost:8000/api/analysis/demo" | Select-Object ok

# Quét thư mục dự án hiện tại
$dir = [uri]::EscapeDataString((Get-Location).Path)
Invoke-RestMethod "http://localhost:8000/api/analysis/scan?dir=$dir" | Select-Object ok, projectName

# Chạy bộ test backend bằng PHP của XAMPP
C:\xampp\php\php.exe vendor\bin\phpunit
```
