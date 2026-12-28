# Báo cáo giai đoạn 7 — Đóng gói Docker & Giao diện Repository GitHub

**Người thực hiện** — Linh  
**Ngày thực hiện** — 27/12/2026

## 1. Đóng gói toàn bộ dự án vào Docker

Đóng gói toàn bộ ứng dụng Git GUI (quản lý Git, Phân tích Codebase và tích hợp GitHub) vào Docker image `git-gui:latest`:

- **[Dockerfile](../Dockerfile)**:
  - Dựa trên `php:8.3-cli`, cài sẵn `git` (`2.47.3`), `gh` (GitHub CLI `2.46.0`), `unzip` và `ca-certificates` (loại bỏ `zenity` không dùng trong container không giao diện đồ họa).
  - Bổ sung cấu hình PHP `/usr/local/etc/php/conf.d/git-gui.ini` (`post_max_size = 40M`, `upload_max_filesize = 40M`, `memory_limit = 256M`) để hỗ trợ payload lớn của `POST /api/analysis/analyze` và `/api/analysis/export`.
  - Cài Composer autoload tối ưu, tạo sẵn `/config`, `/repo`, `/app/.phpunit.cache` có quyền ghi cho user thường (`1000:1000`) và thêm `HEALTHCHECK` kiểm tra `/api/github/status`.
- **[compose.yaml](../compose.yaml)**:
  - Gắn `image: git-gui:latest`, hỗ trợ biến môi trường `PORT` (mặc định `8000`, chỉ bind `127.0.0.1`), `REPO_PATH`, `GIT_GUI_ALLOWED_ROOTS` và `GITHUB_CLIENT_ID`.
  - Volume `git-config:/config` lưu bền vững cả cấu hình danh tính Git (`gitconfig`) lẫn phiên đăng nhập GitHub (`/config/.config/git-gui/`).
- **[.dockerignore](../.dockerignore)** & **[README.md](../README.md)**:
  - Loại bỏ các thư mục không cần đóng gói (`src-tauri/`, `dist/`, `anh/`, `Phase1/`, `plase*/`, `flake.*`…) giữ build context gọn, đồng thời giữ `desktop/` và `backend/tests/` để chạy đủ PHPUnit bên trong container.
  - Cập nhật hướng dẫn Docker trong `README.md`.

## 2. Liệt kê và xem chi tiết Repository GitHub trong ứng dụng

### Backend (`backend/src/GitHub/` & `backend/src/Http/ApiController.php`)
- **[ListGitHubRepositories.php](../backend/src/GitHub/ListGitHubRepositories.php)**: Liệt kê các repository thuộc sở hữu của tài khoản GitHub đang đăng nhập (`affiliation=owner`, sắp xếp theo cập nhật mới nhất), tự chọn `gh api` khi đăng nhập bằng GitHub CLI hoặc REST API `/user/repos` khi đăng nhập bằng OAuth/PAT.
- **[ReadGitHubRepository.php](../backend/src/GitHub/ReadGitHubRepository.php)** & **[github-languages.json](../backend/src/GitHub/github-languages.json)**: Đọc tổng quan repository (mô tả, license, stars/watching/forks, danh sách nhánh kèm SHA, số tags, commit mới nhất, cây thư mục/tệp, contributors, tỷ lệ ngôn ngữ tự cập nhật theo từng nhánh bằng Git Tree API + bộ từ điển đầy đủ 604 ngôn ngữ và 726 màu chính thức từ GitHub Linguist, `README.md`) và nội dung từng tệp văn bản (giải mã base64, nhận diện tệp nhị phân, giới hạn tối đa 1 MB, kiểm tra chặt `owner`/`repo`/`ref`/`path` để chặn path traversal).
- Mở rộng **[GitHubApiClient.php](../backend/src/GitHub/GitHubApiClient.php)** (`fetchUserRepos`, `getJson`), **[GitHubCliClient.php](../backend/src/GitHub/GitHubCliClient.php)** (`fetchUserRepos`, `apiGetJson`) và **[GitHubSessionStore.php](../backend/src/GitHub/GitHubSessionStore.php)** (`loadToken` chỉ dùng nội bộ phía backend).
- Đăng ký 5 endpoint mới trong **[ApiController.php](../backend/src/Http/ApiController.php)** (và hỗ trợ phản hồi nhị phân trong **[router.php](../backend/router.php)**):
  - `GET /api/github/repos` — Danh sách repository của tài khoản (`401` khi chưa đăng nhập).
  - `GET /api/github/repo?owner=...&repo=...&ref=...&path=...` — Chi tiết repository và danh sách tệp/thư mục.
  - `GET /api/github/file?owner=...&repo=...&path=...&ref=...` — Nội dung một tệp trong repository.
  - `POST /api/github/clone` — Tự động `git clone --branch <nhánh> --single-branch` thẳng vào thư mục `Downloads/<repo>-<nhánh>` (ưu tiên `XDG_DOWNLOAD_DIR` hoặc `~/Downloads` nằm trong vùng `PathGuard`, truyền xác thực tạm qua `GIT_CONFIG_*` cho repo private mà không ghi token vào `.git/config`, trả `409` nếu thư mục đích đã tồn tại).
  - `GET /api/github/zip?owner=...&repo=...&ref=...` — Tải tệp nén ZIP của đúng nhánh đang xem với tên `<repo>-<nhánh>.zip`.

### Frontend (`workspace.php`, `app.js`, `style.css`, `manage-github.js`)
- Khi mở tab **GitHub** (biểu tượng thứ 5), **[app.js](../frontend/public/app.js)** ẩn thanh tab `Code & Blame | So sánh | Khôi phục` và hiển thị vùng `#view-github` bên phải (trả lại các tab bình thường khi chuyển về Explorer/Changes/History).
- **Màn hình danh sách repository (`#gh-repos-panel`)** trong **[workspace.php](../frontend/views/workspace.php)**, **[manage-github.js](../frontend/public/github/manage-github.js)** và **[style.css](../frontend/public/style.css)**:
  - Hiển thị lưới thẻ các repository tài khoản đã tạo gồm tên, nhãn `Public`/`Private`/`Fork`, mô tả, ngôn ngữ, nhánh mặc định, số sao, ngày cập nhật, tìm kiếm theo từ khóa và lọc Public/Private; bấm vào thẻ để mở trang chi tiết repo.
- **Trang chi tiết repository kiểu GitHub (`#gh-repo-detail`)** khi bấm vào một repo:
  - Thanh tiêu đề: nút **← Danh sách**, avatar chủ sở hữu, tên repo, nhãn hiển thị, chỉ số `Watch / Fork / Star` và liên kết mở ngoài.
  - Cột chính: ô chọn **Branch**, số lượng **Branches / Tags**, ô lọc **Go to file...**, nút **`<> Code ▾`** mở menu gồm 2 nút **Clone** (tự động `git clone` nhánh đang chọn thẳng vào thư mục `Downloads/<repo>-<nhánh>` + nút mở ngay repo vừa clone) và **Tải ZIP** (tải trực tiếp `<repo>-<nhánh>.zip`), breadcrumb điều hướng thư mục, thanh **Commit mới nhất** (avatar, tác giả, tiêu đề, mã ngắn, ngày), bảng thư mục & tệp dùng icon `vscode-icons` (bấm thư mục đi sâu vào trong, bấm tệp xem mã nguồn có tô cú pháp Dracula bằng `highlightCodeLines`), và khung xem trước **README**.
  - Cột phụ: **About** (mô tả, Readme, license, stars, watching, forks), **Contributors** (avatar + tài khoản) và **Languages** (thanh màu phân bố tỷ lệ % từng ngôn ngữ).

## 3. Kết quả kiểm thử

| Nội dung | Kết quả |
|---|---|
| Cú pháp PHP (`php -l`) trên toàn bộ tệp mới và sửa đổi | Đạt. |
| PHPUnit cục bộ trên PHP 8.3.38 (`vendor/bin/phpunit`) | Đạt **55 test và 422 assertion** (gồm các ca test mới cho `ListGitHubRepositories`, `ReadGitHubRepository` kể cả Languages theo nhánh với bộ từ điển đầy đủ GitHub Linguist, tải ZIP `<repo>-<nhánh>.zip`, `git clone --branch` thực tế vào `Downloads` + chặn ghi đè `409`, `/api/github/{repos,repo,file,clone,zip}` và chặn path traversal trong [GitHubAuthTest.php](../backend/tests/GitHubAuthTest.php)). |
| Build Docker image `git-gui:latest` | Thành công (có sẵn `gh 2.46.0`, `git 2.47.3`, `post_max_size=40M`). |
| PHPUnit bên trong container (`--user 1000:1000`) | Đạt **54 test và 389 assertion**. |
| Smoke test HTTP thực tế trên container chạy nền (mount `/repo`) | Qua 5/5: `GET /`, `GET /analysis/index.html`, `GET /api/check?cwd=/repo` (`isRepository: true`), `GET /api/analysis/scan?dir=/repo`, `GET /api/github/status` (`cliAvailable: true`). |
| Trải nghiệm trực tiếp trên trình duyệt với tài khoản GitHub thật | Chưa xác nhận trực quan trong phiên agent (cần thử trực tiếp bằng `docker compose up -d` hoặc `php -S`). |

## 4. Chạy bằng Docker

```bash
HOST_UID=$(id -u) HOST_GID=$(id -g) REPO_PATH=/duong/dan/repo docker compose up -d
```

Mở `http://localhost:8000` (repo mount nằm ở `/repo`). Dừng bằng `docker compose down`.
