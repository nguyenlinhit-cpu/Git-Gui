# Báo cáo Phase 1 — Linh

Ngày: 06/12/2026. Phần này nối tiếp phần logic backend của Vy (`report.vy.md`): đưa các chức năng lên giao diện, thêm init / danh tính git / chọn thư mục, sửa lỗi và sắp xếp lại backend.

Cách test và lệnh chạy test CLI: xem thư mục [`LinhTest/`](LinhTest/README.md).

## 1. Tóm tắt

| # | Việc | Kết quả |
| --- | --- | --- |
| 1 | Thêm chức năng `git init` (trước đây app không tạo được repo, mở thư mục chưa phải repo là mọi API đều lỗi) | `InitCommand`, `POST /api/init`, nút **Khởi tạo repo** |
| 2 | Sửa lỗi status: tên nhánh của repo mới và upstream | `branch` đúng `main` thay vì `"No commits yet on main"`; `upstream` không còn luôn `null` |
| 3 | Dùng được với thư mục ngoài dự án | Biến môi trường `GIT_GUI_ALLOWED_ROOTS`, mặc định cho phép cả thư mục home |
| 4 | Bắt buộc nhập tên/email git trước khi commit | `IdentityCommand`, `GET/POST /api/identity`, mục **Danh tính git** |
| 5 | Nút chọn thư mục làm repo | `DirectoryBrowser`, `GET /api/browse`, hộp thoại **Chọn thư mục…** |
| 6 | Bảo mật cho server local | Chặn Host lạ, Origin lạ, POST không phải JSON |
| 7 | Tạo repo xong tự `git add .` | Ô tick **Add tất cả file sau khi tạo** |
| 8 | Nút Commit | Mục **Commit**: danh sách file đã add, nút Add tất cả, ô nội dung, nút Commit |
| 9 | Nút Log | Mục **Lịch sử commit**, 20 commit/trang, nút Xem thêm |
| 10 | Diff và Blame trên giao diện | Mục **Diff** (tô màu) và **Blame**; bấm commit trong log để xem diff |
| 11 | Sắp xếp lại backend | `router.php` từ 394 dòng còn ~50 dòng; tách `Http/`, logic về `Commands/` và `Fs/` |

Kết quả cuối: `vendor/bin/phpunit` **OK (34 tests, 226 assertions)** — trước Phase 1 của Linh là 15 test.

## 2. File đã thêm / chỉnh sửa

### Thêm mới

| File | Vai trò |
| --- | --- |
| `backend/src/Git/Commands/InitCommand.php` | `git init` + đặt nhánh đầu (mặc định `main`); chặn tạo repo lồng trong repo khác; kiểm tra tên nhánh; `runWithAddAll()` = init rồi `git add .`. |
| `backend/src/Git/Commands/IdentityCommand.php` | Đọc/ghi `user.name`, `user.email` (`--global`); `assertConfigured()` dùng trước khi commit. |
| `backend/src/Fs/PathGuard.php` | Giới hạn mọi thao tác trong `allowed_roots`; `fromConfig()`; hỗ trợ gốc `/`. |
| `backend/src/Fs/DirectoryBrowser.php` | Liệt kê thư mục con cho nút "Chọn thư mục" (ẩn thư mục ẩn, ẩn symlink trỏ ra ngoài, tối đa 1000 mục, đánh dấu repo). |
| `backend/src/Http/ApiController.php` | Mỗi API một hàm; `ROUTES` liệt kê toàn bộ endpoint. |
| `backend/src/Http/Request.php` | Đọc method, header, query, body JSON (nhận mảng qua constructor để test được). |
| `backend/src/Http/RequestGuard.php` | Chặn request không đến từ trang Git GUI. |
| `backend/src/Http/JsonResponse.php`, `HttpException.php` | Gửi JSON; lỗi request kèm mã HTTP. |
| `backend/tests/DirectoryBrowserTest.php` | 6 test chọn thư mục / vùng cho phép. |
| `backend/tests/HttpTest.php` | 5 test đọc request và chặn request lạ. |
| `Phase1/report.linh.md` | Báo cáo này. |
| `Phase1/LinhTest/README.md`, `api-smoke-test.sh` | Danh sách thao tác đã test, lệnh chạy test CLI, script test API tự động. |

### Chỉnh sửa

| File | Thay đổi |
| --- | --- |
| `backend/router.php` | Viết lại thành điểm vào gọn: chặn request lạ → `ApiController` → JSON. |
| `backend/config/app.php` | `allowed_roots` = gốc dự án + home + `GIT_GUI_ALLOWED_ROOTS`; thêm `allowed_hosts`. |
| `backend/src/Git/Commands/StatusCommand.php` | Tách `parseBranchHeader()`: repo chưa commit, upstream `main...origin/main`, detached HEAD → `null`. |
| `backend/src/Git/Commands/CommitCommand.php` | Bắt buộc có tên/email; lỗi "không có gì để commit" có thông báo rõ (git in ra stdout chứ không phải stderr). |
| `backend/src/Git/Commands/LogCommand.php` | Repo chưa có commit trả danh sách rỗng thay vì lỗi. |
| `backend/tests/GitCommandsTest.php` | Thêm 11 test; cô lập cấu hình git (`GIT_CONFIG_GLOBAL` tạm, `GIT_CONFIG_NOSYSTEM`). |
| `frontend/public/index.html`, `app.js` | Chọn thư mục, init (+ add), danh tính git, commit, log, diff, blame. |
| `Dockerfile` | `ENV GIT_GUI_ALLOWED_ROOTS=/repo` để repo mount vào `/repo` dùng được. |
| `README.md`, `file-structure.md` | Cập nhật hướng dẫn và cây thư mục. |

## 3. Chi tiết

### 3.1. git init
- `git init -q` rồi `git symbolic-ref HEAD refs/heads/<nhánh>` thay cho `git init -b`, để chạy được cả git < 2.28.
- Từ chối khi thư mục đã là repo **hoặc nằm bên trong** một repo (tránh repo lồng nhau).
- Tên nhánh kiểm tra bằng `git check-ref-format --branch`, không được bắt đầu bằng `-`.
- `addAll: true`: chạy `git add -A` (tương đương `git add .` ở gốc repo, tôn trọng `.gitignore`). Nếu add lỗi thì repo vẫn được tạo, lỗi trả riêng trong `add.error`.

### 3.2. Sửa status
- Repo chưa commit: git in `## No commits yet on main` (git cũ: `Initial commit on main`) → `branch = "main"`.
- Có upstream: git in `main...origin/main` **không có dấu cách**, regex cũ chờ ` ... ` nên `branch` thành `"main...origin/main"` và `upstream` luôn `null` → đã sửa, kèm `ahead`/`behind`.
- Detached HEAD (`HEAD (no branch)`) → `branch = null`.

### 3.3. Thư mục được phép
- Mặc định: thư mục dự án + thư mục home (`HOME` / `USERPROFILE`).
- Thêm bằng `GIT_GUI_ALLOWED_ROOTS` (ngăn cách `:`, Windows `;`); `/` = toàn máy.
- So sánh theo ranh giới thư mục, không phân biệt hoa thường trên Windows; `..` và symlink được `realpath` trước khi kiểm tra.

### 3.4. Danh tính git (bắt buộc trước commit)
- Trước khi commit kiểm tra `user.name` và `user.email` thực tế trong repo (local ghi đè global). Thiếu thì báo đúng cái thiếu: *"Chưa cấu hình user.name và user.email…"*.
- Lưu bằng `git config --global`. Tên không được rỗng / chứa `<`, `>` / xuống dòng; email phải dạng `ten@domain`.

### 3.5. Bảo mật server local
Server chạy trên máy người dùng, nên một trang web lạ đang mở trong trình duyệt có thể gửi request tới `localhost:8000`. Đã chặn:
- `Host` không phải `localhost` / `127.0.0.1` / `[::1]` → 403 (chống DNS rebinding).
- `Origin` khác `Host` → 403.
- POST không phải `application/json` → 415 (JSON buộc trình duyệt gửi preflight CORS, server không chấp nhận).

### 3.6. Giao diện
- **Chọn thư mục…**: hộp thoại duyệt thư mục phía server (trình duyệt không cho trang web biết đường dẫn thật); repo có nhãn "(repo)".
- **Khởi tạo repo**: kèm ô tick add tất cả; hiện số file đã add.
- **Danh tính git**: cảnh báo đỏ khi chưa cấu hình.
- **Commit**: chỉ bấm được khi có tên/email, có file đã add và có nội dung; ghi rõ lý do khi chưa bấm được.
- **Lịch sử commit**: mã, nội dung, tác giả, thời gian (giờ VN); 20 commit/trang; bấm một dòng để xem diff.
- **Diff**: chưa add / đã add / giữa 2 commit, lọc theo file, tô màu dòng thêm/xoá; commit đầu tiên được so với cây rỗng.
- **Blame**: theo file và khoảng dòng; dòng chưa commit tô vàng.

### 3.7. Sắp xếp lại backend

```
backend/src/
├── Http/          giao tiếp với frontend: ApiController, Request, RequestGuard, JsonResponse, HttpException
├── Fs/            hệ thống file: PathGuard, DirectoryBrowser
└── Git/           lớp nền chạy git; Commands/ (mỗi lệnh một class); Dto/
```

- Logic "init rồi add" từ router → `InitCommand::runWithAddAll()`.
- Logic đọc `allowed_roots` từ router → `PathGuard::fromConfig()`.
- Đọc tham số, chặn request, trả JSON từ router → `Http/`.
- `Http` không chứa logic git hay thư mục. Thêm API mới: viết logic ở `Commands`/`Fs`, thêm một hàm vào `ApiController` và một dòng vào `ROUTES`.

## 4. API (sau Phase 1)

| Method | Endpoint | Tham số chính | Response chính |
| --- | --- | --- | --- |
| GET | `/api/check` | `cwd` | `gitPath`, `version`, `cwd`, `isRepository`, `allowedRoots` |
| GET | `/api/browse` | `path` (bỏ trống = danh sách gốc) | `browse`: `path`, `parent`, `entries`, `truncated` |
| POST | `/api/init` | body: `cwd`, `initialBranch`, `addAll` | `init.path`, `add.staged` hoặc `add.error` |
| GET | `/api/identity` | `cwd` (tuỳ chọn) | `identity`: `name`, `email`, `configured` |
| POST | `/api/identity` | body: `name`, `email` | `identity` |
| GET | `/api/status` | `cwd` | `status` |
| POST | `/api/add` | body: `cwd`, `paths`, `all`, `update` | `add` |
| POST | `/api/commit` | body: `cwd`, `message`, `amend`, `allowEmpty`, `all` | `commit` |
| GET | `/api/log` | `cwd`, `limit`, `skip`, `revision`, `path` | `commits` |
| GET | `/api/diff` | `cwd`, `mode`, `from`, `to`, `path` | `diff` |
| GET | `/api/blame` | `cwd`, `file`, `lineStart`, `lineEnd`, `revision` | `lines` |

Lỗi: `{"ok": false, "error": "..."}`, lỗi từ git kèm `exitCode`, `stderr`. Mã HTTP: 400 (thao tác/tham số), 403 (bị chặn), 405 (sai method, kèm `Allow`), 415 (không phải JSON), 500 (lỗi máy chủ / không tìm thấy git).

## 5. Kiểm tra đã thực hiện

Chi tiết từng thao tác và lệnh: [`LinhTest/README.md`](LinhTest/README.md).

1. `vendor/bin/phpunit`: **OK (34 tests, 226 assertions)**.
2. `php -l` cho mọi file PHP mới/sửa; `node --check frontend/public/app.js` không lỗi.
3. Test API qua server thật (`php -S`) với curl, trên repo tạm: đủ 11 endpoint, cả trường hợp đúng và lỗi. Đã gom thành script `LinhTest/api-smoke-test.sh`.
4. Thử trên thư mục thật `~/Test03`: check → init → add → diff staged; commit bị chặn đúng vì máy chưa có tên/email git.
5. Môi trường: Linux (NixOS), PHP 8.5.13, git 2.56.1, PHPUnit 11.5.58.

## 6. Sự cố trong lúc test (đã xử lý)

- Một server test chưa tắt hẳn (lệnh tắt server tắt nhầm chính shell của nó), lần test kế tiếp gọi trúng server cũ không được cô lập cấu hình nên ghi tên/email thử vào `~/.gitconfig` thật. File này trước đó không tồn tại và chỉ chứa giá trị thử nên đã xoá. Từ đó: test luôn dùng `GIT_CONFIG_GLOBAL` tạm và tắt server theo đúng PID (`kill $!`) — script trong `LinhTest/` làm theo cách này.
- Khi làm theo hướng dẫn test trong thư mục dự án (`demo-repo` nằm trong dự án), thư mục dự án đã là repo nên `/api/init` từ chối (đúng) và các lệnh add/commit chạy lên repo dự án, tạo commit thử `first`. Hướng dẫn test sau đó đã đổi sang dùng thư mục tạm ngoài dự án.

## 7. Chưa kiểm chứng / còn lại

- Chưa bấm thử giao diện trên trình duyệt (hộp thoại chọn thư mục, commit, log, diff, blame); mới kiểm tra API và cú pháp JS.
- Chưa chạy trên Windows và chưa build lại Docker image sau các thay đổi.
- Diff commit đầu tiên dùng cây rỗng SHA-1, chưa hỗ trợ repo SHA-256.
- Chưa có: push/pull, nhánh, xử lý xung đột merge, unstage/discard từng file.
- Repo dự án còn commit thử `first` (chứa `demo-repo/a.txt`, email mẫu) — nên làm lại commit đầu với tên/email thật.
