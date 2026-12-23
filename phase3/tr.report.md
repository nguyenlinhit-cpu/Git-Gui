# Báo cáo & Tài liệu bàn giao UX/UI – Nguyễn Quang Trí (23–24/12/2026)

Tài liệu này mô tả các thay đổi giao diện Git GUI theo phong cách Zig, các lỗi đã khắc phục, hợp đồng API mà frontend đang gọi và danh sách việc cần làm tiếp để các thành viên khác xem và phát triển tiếp.

## 1. Thông tin nhánh và phạm vi tệp

- **Nhánh làm việc:** `UX/UI-(-trí)` (commit nền: `0e17742 Cap nhat giao dien Git GUI`, 14 commit trên repo gốc).
- **Repo Git gốc:** `<thu-muc-repo>\Git-Gui`
- **Thư mục UI/UX để nộp/xem nhanh:** `Downloads\Git-Gui-UX-UI-tr-\Git-Gui-UX-UI-tr-` *(bản giải nén không có `.git`; mọi thao tác commit/push phải thực hiện tại repo Git gốc).*
- **Tệp frontend đã chỉnh sửa:**
  - `frontend/public/index.php` (layout kiểu IDE, theme Dark/Light, icon SVG, CSS huy hiệu `zig-badge-v2`, banner `#check-error`).
  - `frontend/public/app.js` (render bằng `textContent`, đồng bộ state/đường dẫn, tự nạp tab đang mở, fallback API).

## 2. Bố cục và tính năng giao diện đã hoàn thiện

- **Thanh trên (`topbar`):** Ô nhập đường dẫn repository (`#cwd`), nút `Chọn thư mục...` (`#browse-open`), `Kiểm tra` (`#check-submit`), `Cấu hình Repo` (`#open-meta`), nút đổi giao diện `Light / Dark` (`#toggle-theme`).
- **Thanh dọc (`activity-bar`):** 3 icon SVG đơn sắc nét mảnh cho **Explorer**, **Changes**, **History** (thay emoji) và nút mở cấu hình repo/danh tính Git.
- **Cột Explorer (`#side-explorer`):** Cây thư mục có mũi tên đóng/mở, mã loại tệp (`PH`, `JS`, `ZG`, `DK`, `MD`, `SH`, `{}`, `TX`), chấm đánh dấu thư mục có thay đổi, nhãn trạng thái (`S`, `M`, `U`, `!`) và ô lọc tệp (`#explorer-filter`).
- **Cột Changes (`#side-changes`):** Chia 4 nhóm `Xung đột`, `Đã stage`, `Chưa stage`, `Tệp mới`; bộ lọc `Tất cả / Chưa stage / Đã stage` kèm số lượng; nút `Add tất cả` và `Commit` (hỗ trợ `Ctrl + Enter`).
- **Cột History (`#side-history`):** Danh sách commit phân trang (`LOG_PAGE = 20`) gồm `shortHash`, tiêu đề, tác giả, ngày giờ (`vi-VN`) và nút `Tải thêm`.
- **Vùng chính:** 3 tab **Code & Blame** (`#view-code`), **So sánh** (`#view-diff`), **Khôi phục** (`#view-restore`) và nút **Stage tệp** (`#code-stage-btn`).
- **Thanh trạng thái đáy (`statusbar`):** Đèn trạng thái, thông báo kèm nút `Chi tiết`, đường dẫn repo, nhánh hiện tại, tổng số tệp thay đổi và số tệp đã stage.
- **Huy hiệu & bộ đếm (`zig-badge-v2`):**
  - `#badge-changes`: viền cắt nền `var(--bar)`, đổ bóng, hiệu ứng nảy (`badgePop`) khi số thay đổi cập nhật, tự ẩn khi bằng `0`, đổi màu theo ưu tiên: **Đỏ** (`#ef4444` – có xung đột), **Cam** (`#f97316` – có tệp chưa stage/mới), **Xanh lá** (`#16a34a` – chỉ còn tệp đã stage).
  - Các pill đếm màu ở đầu từng nhóm và tô màu dòng tóm tắt `staged · sửa · mới`.
  - Lưu ý logic: `#badge-changes` đếm số tệp duy nhất theo `dirtyMap.size` (một tệp vừa staged vừa sửa tiếp tính là `1` trên huy hiệu, nhưng vẫn hiện ở cả nhóm `Đã stage` và `Chưa stage`).

## 3. Các lỗi đã khắc phục

| Vấn đề | Nguyên nhân | Cách đã sửa |
| --- | --- | --- |
| Hộp *"Chưa mở repository Git"* đè lên `<main>`, thanh trạng thái bị đẩy khuất | `#not-repo-card` nằm trong `#workspace` và `.empty-state { display: grid; }` ghi đè `[hidden]` | Tách `#not-repo-card` ra ngang hàng `#workspace`, thêm `[hidden] { display: none !important; }`, khóa `html, body { height: 100%; overflow: hidden; }` |
| Thanh công cụ `#code-form` bị cắt nửa chiều cao | `.view-pane` thiếu `min-height: 0` / nút không khóa `flex-shrink` | Cố định `.toolbar { flex-shrink: 0; }`, `.toolbar .btn, input, select { flex-shrink: 0; height: 30px; }` và `.view-pane { flex: 1; min-height: 0; overflow: auto; }` |
| Đổi đường dẫn repo lỗi nhưng vẫn kẹt dữ liệu nhánh cũ (`UX/UI-(-trí)`) | `loadCheck()` không điền ngược `data.cwd` vào `#cwd` và không xóa dữ liệu cũ khi `/api/check` thất bại | Đồng bộ `#cwd = data.cwd`, thêm `clearRepoPanelState()`, hiển thị `#check-error` ngay dưới `<header>`, khóa nút `Kiểm tra` khi đang gọi API |
| Bấm `Kiểm tra` xong cột Explorer trắng trơn | `resetRepoViews()` đặt `explorerLoadedOnce = false`, sau đó `if (explorerLoadedOnce)` bỏ qua việc nạp lại | Tự động gọi `loadExplorerList()` hoặc `loadLog(true)` theo tab dọc đang mở ngay sau `loadCheck()` |
| Lệch cột bảng Blame, sai màu diff, nguy cơ XSS | Thiếu 1 ô ngày khi dòng trùng commit; quy tắc `+`/`-` đặt trước `+++`/`---`; dùng `innerHTML` | Chuyển toàn bộ render sang `textContent`, thêm ô trống đủ cột cho Blame, đảo thứ tự `DIFF_COLORS` |
| Xem diff của commit đầu tiên bị lỗi | Commit gốc không có commit cha (`hash^`) | Fallback tự động sang `EMPTY_TREE` (`4b825dc642cb6eb9a060e54bf8d69288fbee4904`) |
| `History` chỉ hiện 1 commit ở bản `Downloads\Git-Gui-Logic-v-` | Bản ZIP giải nén lồng (`Git-Gui-Logic-v-\Git-Gui-Logic-v-` không có `.git`), thư mục ngoài chỉ có 1 commit `b1d8f09 (bản ZIP chỉ có 1 commit)` | Đã xác nhận `/api/log` bình thường; dùng repo gốc `Documents\GitHub\Git-Gui` để test đủ 14 commit |

## 4. Hợp đồng API mà `frontend/public/app.js` đang sử dụng

Thành viên làm backend hoặc refactor frontend cần giữ khớp các endpoint và trường dữ liệu sau:

- **Nhóm API nền:**
  - `GET /api/check[?cwd=...]` → `{ ok, gitPath, version, cwd, isRepository, allowedRoots, error?, stderr? }`
  - `POST /api/init` `{ cwd, addAll }` → `{ ok, init: { path }, add?: { staged, error?, stderr? } }`
  - `GET /api/browse[?path=...]` → `{ ok, browse: { path, parent, entries: [{ name, path, isRepository }], truncated } }`
  - `POST /api/pick-folder` `{ start }` → `{ ok, folder?, unsupported?, error? }` *(tự fallback về `/api/browse` nếu backend không hỗ trợ hoặc trả 404)*
  - `GET /api/identity[?cwd=...]` & `POST /api/identity` `{ name, email }` → `{ ok, identity: { configured, name, email } }`
  - `GET /api/status?cwd=...` → `{ ok, status: { branch, staged, unstaged, untracked, conflicted? | conflicts? } }`
  - `POST /api/add` `{ cwd, all: true }` hoặc `{ cwd, paths: [...] }` *(hằng `ADD_PATHS_FIELD = 'paths'` nằm đầu file `app.js` — chỉnh tại đây nếu backend dùng tên trường khác)*
  - `POST /api/commit` `{ cwd, message }` → `{ ok, commit: { shortHash, output } }`
  - `GET /api/log?cwd=...&limit=20&skip=0` → `{ ok, commits: [{ hash, shortHash, subject, body, author, email, date }] }`
  - `GET /api/diff?cwd=...&mode=(worktree|staged|commits)&from=...&to=...&path=...` → `{ ok, diff: { files: [{ path, newPath, additions, deletions }], raw } }`
  - `GET /api/blame?cwd=...&file=...&lineStart=...&lineEnd=...` → `{ ok, lines: [{ hash, shortHash, summary, author, authorDate, finalLine, content }] }`
- **Nhóm API mở rộng cho giao diện Zig:**
  - `GET /api/explorer?cwd=...` → `{ ok, files: [...] }`
  - `GET /api/explorer?cwd=...&file=...` → `{ ok, code }`
  - `POST /api/restore` `{ cwd, scope: 'repo' | 'file', hash, file? }` → `{ ok }`

## 5. Hướng dẫn chạy kiểm thử (Windows / PowerShell)

```powershell
Set-Location -LiteralPath '<thu-muc-repo>\Git-Gui'

# Nếu PowerShell báo không nhận ra lệnh php, tự dò php.exe:
if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    $phpExe = @(
        'C:\xampp\php\php.exe',
        'C:\php\php.exe',
        'C:\laragon\bin\php\php*\php.exe',
        'C:\tools\php*\php.exe',
        "$env:ProgramFiles\PHP*\php.exe",
        "$env:USERPROFILE\scoop\apps\php\current\php.exe",
        "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\*PHP*\php.exe"
    ) | ForEach-Object { Get-Item -Path $_ -ErrorAction SilentlyContinue } |
        Sort-Object FullName -Descending |
        Select-Object -First 1 -ExpandProperty FullName
    if ($phpExe) { $env:Path = "$(Split-Path -Parent $phpExe);$env:Path" }
}

php -S localhost:8000 -t frontend/public backend/router.php
```

Mở `http://localhost:8000` và nhấn **`Ctrl + F5`** để tải lại không dùng cache. *(Dự án cũng có `compose.yaml` nếu muốn chạy qua Docker.)*

## 6. Lưu ý & việc cần làm tiếp cho người tiếp quản

1. **Rà soát thay đổi `backend/` trước khi commit toàn bộ:** Repo gốc hiện có 36 tệp `M` (`backend/`, `composer.lock`, `phpunit.xml.dist`) và 2 tệp mới (`backend/src/Git/Commands/ExplorerCommand.php`, `backend/src/Git/Commands/RestoreCommand.php`). Cần chạy `git diff -w --ignore-cr-at-eol --stat -- backend composer.lock phpunit.xml.dist` để tách biệt code đổi thật với lệch `CRLF/LF`. Nếu nhánh backend chưa có `/api/explorer`, `/api/restore` và `paths` cho `/api/add` thì cần ghép kèm `ApiController.php`, `router.php`, `AddCommand.php`, `ExplorerCommand.php`, `RestoreCommand.php`.
2. **Tách `frontend/public/app.js` thành nhiều module nhỏ** (ES modules hoặc theo từng nhóm tính năng: `api.js`, `explorer.js`, `changes.js`, `history.js`, `diff-blame.js`, `restore.js`) để dễ đọc và chia việc song song.
3. **Kiểm tra cú pháp & kiểm thử giao diện:**
   - `php -l frontend/public/index.php` (khi có `php` trong `PATH`).
   - `node --check frontend/public/app.js` (nếu có Node).
   - Kiểm tra cả **Dark / Light**, repo rỗng chưa có commit, diff của commit đầu tiên, đường dẫn repo không hợp lệ (hiện `#check-error`, nút `Kiểm tra` không bị treo) và trường hợp tệp vừa staged vừa sửa tiếp.
4. **Cải tiến UX gợi ý:** Thêm thông báo toast góc dưới khi stage/commit/khôi phục hoặc gặp lỗi; đổi nút `Commit` khi bị disabled sang tông xám rõ ràng hơn.