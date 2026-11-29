# Báo cáo phần logic backend (status, add, commit, log, diff, blame)

## 1. Thông tin chung

- Nguồn: https://github.com/nguyenlinhit-cpu/Git-Gui/tree/main
- Thư mục làm việc/output: `D:\logic_vy`
- Phạm vi: **chỉ viết/phần logic backend**. Không sửa `frontend/`, không commit và không push lên GitHub.
- Stack: PHP 8.2+ thuần (không framework), tái dùng lớp `App\Git\GitRunner` có sẵn (chạy git qua `proc_open`, truyền argv dạng mảng).

## 2. File đã thêm / chỉnh sửa

### Thêm mới

| File | Vai trò |
| --- | --- |
| `backend/src/Git/GitRepository.php` | Đại diện repo với cwd cố định; `run()` / `runOrFail()`; chặn path rỗng, ký tự NUL và revision bắt đầu bằng `-`. |
| `backend/src/Git/Commands/StatusCommand.php` | Parse output `git status --porcelain=v1 -z --branch`. |
| `backend/src/Git/Commands/AddCommand.php` | `git add` theo path / `-A` / `-u`. |
| `backend/src/Git/Commands/CommitCommand.php` | `git commit -m`, trả hash sau khi commit. |
| `backend/src/Git/Commands/LogCommand.php` | `git log` với delimiter điều khiển, lọc limit/skip/revision/path. |
| `backend/src/Git/Commands/DiffCommand.php` | `git diff` worktree / staged / giữa 2 commit, parse file + hunk. |
| `backend/src/Git/Commands/BlameCommand.php` | Parse `git blame --line-porcelain` thành từng dòng. |
| `backend/src/Git/Dto/StatusEntry.php`, `StatusResult.php` | DTO kết quả status. |
| `backend/src/Git/Dto/CommitResult.php` | DTO kết quả commit. |
| `backend/src/Git/Dto/LogEntry.php` | DTO một commit trong log. |
| `backend/src/Git/Dto/DiffFile.php`, `DiffResult.php` | DTO diff (raw text + tóm tắt file/hunk). |
| `backend/src/Git/Dto/BlameLine.php` | DTO một dòng blame. |
| `backend/tests/GitCommandsTest.php` | 8 test mới cho 6 chức năng + validate đầu vào. |
| `report.vy.md` | Báo cáo này. |

### Chỉnh sửa

| File | Thay đổi |
| --- | --- |
| `backend/router.php` | Giữ nguyên `/api/check`; thêm 6 endpoint API cho status/add/commit/log/diff/blame, kiểm tra method, đọc/ghi JSON, giới hạn thư mục. |
| `backend/config/app.php` | Thêm cấu hình `allowed_roots` (mặc định là gốc dự án). |
| `file-structure.md` | Cập nhật cây thư mục và danh sách endpoint cho khớp mã mới. |

## 3. Chi tiết từng chức năng

### 3.1. status

- Lệnh: `git status --porcelain=v1 -z --branch --untracked-files=all`.
- Parse được:
  - `branch`, `upstream`, `ahead`, `behind` từ dòng `## ...`.
  - Các file `staged`, `unstaged`, `untracked`, `conflicted`.
  - Trường hợp rename/copy: output dạng `XY new\0old\0` nên lưu thêm `oldPath`.
- Output `toArray()` có cả danh sách path theo nhóm và `files` với cặp ký tự `index`/`worktree`.

### 3.2. add

- Ba chế độ:
  - `paths`: `git add -- <path>...`
  - `all`: `git add -A`
  - `update`: `git add -u` (chỉ file đã theo dõi, kể cả xóa).
- Dùng `--` để path bắt đầu bằng `-` không bị hiểu là option; chặn path rỗng/ký tự NUL.

### 3.3. commit

- Lệnh: `git commit -m <message>` + tuỳ chọn `--amend`, `--allow-empty`, `-a`.
- Message truyền qua argv nên không cần shell, không sợ injection.
- Sau commit, chạy `git rev-parse HEAD` và `git rev-parse --short HEAD` để trả `hash` / `shortHash`.
- Chặn message rỗng hoặc chỉ chứa khoảng trắng.

### 3.4. log

- Dùng format riêng với delimiter `%x1F` (giữa các field) và `%x1E` (giữa các commit) để subject/body có newline vẫn parse đúng.
- Trả: `hash`, `shortHash`, `author`, `email`, `date` (ISO 8601), `subject`, `body`.
- Tham số: `limit` (1..1000), `skip`, `revision`, `path`. Revision/path được validate trước khi đưa vào argv.

### 3.5. diff

- Ba chế độ:
  - `worktree`: thay đổi chưa stage.
  - `staged`: `git diff --cached`.
  - `commits`: `git diff <from> <to>` (bắt buộc cả hai revision).
- Cờ cố định: `--no-color`, `--no-ext-diff`, `--no-textconv`, `--unified=3`, `-c core.quotePath=false`.
- Trả `raw` (unified diff để hiển thị) và `files`: `path`, `oldPath`, `newPath`, `additions`, `deletions`, `hunks`.

### 3.6. blame

- Lệnh: `git blame --line-porcelain [-L start,end] [revision] -- <file>`.
- Parse header dạng `hash oldLine finalLine [numLines]`, metadata `author`, `author-mail`, `author-time`, `summary`, và nội dung sau dấu tab.
- Nhận diện commit biên (hash có tiền tố `^`) qua cờ `boundary`.
- Hỗ trợ giới hạn dòng và blame theo revision cụ thể.

## 4. API backend (JSON)

| Method | Endpoint | Tham số chính | Response chính |
| --- | --- | --- | --- |
| GET | `/api/check` | - | `ok`, `gitPath`, `version`, `cwd`, `isRepository` (giữ nguyên cũ) |
| GET | `/api/status` | `cwd` | `status` |
| POST | `/api/add` | body: `cwd`, `paths`, `all`, `update` | `add` |
| POST | `/api/commit` | body: `cwd`, `message`, `amend`, `allowEmpty`, `all` | `commit` |
| GET | `/api/log` | `cwd`, `limit`, `skip`, `revision`, `path` | `commits` |
| GET | `/api/diff` | `cwd`, `mode`, `from`, `to`, `path` | `diff` |
| GET | `/api/blame` | `cwd`, `file`, `lineStart`, `lineEnd`, `revision` | `lines` |

Lỗi trả về `{"ok": false, "error": "...", "exitCode": ..., "stderr": ...}` với HTTP 400 (lỗi thao tác/git) hoặc 500 (lỗi hệ thống). Sai method trả 405 kèm header `Allow`.

## 5. An toàn và validate

- Mọi lệnh git đều đi qua `GitRunner` (argv array, `bypass_shell`), không nối chuỗi shell.
- API chỉ thao tác trong `allowed_roots`; so sánh path theo boundary (`/` hoặc `\`) và không phân biệt hoa thường trên Windows. Muốn mở repo mount Docker, thêm `/repo` vào `allowed_roots` trong `backend/config/app.php`.
- Revision không được bắt đầu bằng `-`; path/file/message không được chứa NUL hoặc rỗng.
- Body JSON POST giới hạn 1 MB; method được kiểm tra theo từng endpoint.
- Không tự động add/commit/push trong repo đang làm việc; mọi thay đổi chỉ xảy ra khi gọi API có chủ đích.

## 6. Kiểm tra đã thực hiện

1. `php -l`: tất cả file PHP trong `backend/` đều không lỗi cú pháp.
2. `vendor/bin/phpunit`: **OK (12 tests, 93 assertions)** — gồm 4 test có sẵn + 8 test mới.
3. Smoke test qua server thật:
   - Chạy `php -S 127.0.0.1:8123 -t frontend/public backend/router.php`.
   - Gọi thành công `/api/check`, `/api/status`, `/api/log`, `/api/diff`, `/api/blame`, `/api/add`, `/api/commit` trên một repo tạm nằm trong `allowed_roots`.
   - Kiểm tra luôn trường hợp lỗi: commit message rỗng, JSON thiếu/không hợp lệ.
   - Dọn repo tạm và dừng server sau khi test; `git status` của repo làm việc chỉ còn các thay đổi nguồn ở backend.
4. Môi trường test: PHP 8.3.37 (bản portable tải về temp, do máy không có PHP trong PATH), Composer 2.11.3, git 2.49.0.windows.1.

## 7. Cách chạy lại

```bash
composer install
vendor/bin/phpunit
php -S localhost:8000 -t frontend/public backend/router.php
```

## 8. Ghi chú / giới hạn

- `commit` cần `user.name` / `user.email` đã cấu hình trong repo (hoặc global).
- Chưa xử lý giao diện xung đột merge, hiển thị nhị phân hay đồ thị commit — những phần đó thuộc frontend/round sau.

