# Báo cáo giai đoạn 7 — Đăng nhập và đăng xuất GitHub

**Người thực hiện** — Vỹ  
**Ngày thực hiện** — 27/12/2026

## Tổ chức module GitHub trong backend

Xây dựng mới nhóm tính năng xác thực GitHub trong `backend/src/GitHub/` (ngang hàng với `Git`, `Http`, `Machine` và `CodebaseAnalysis`, theo chuẩn PSR-4 `App\GitHub`, không bổ sung thư viện ngoài):

- **[GitHubCliClient.php](../backend/src/GitHub/GitHubCliClient.php)**: Tích hợp trực tiếp GitHub CLI (`gh`) để đăng nhập bằng trình duyệt (`gh auth login --hostname github.com --git-protocol https --web --skip-ssh-key --insecure-storage`) mà không cần người dùng tự tạo OAuth App hay Client ID. Chạy nền tách luồng trong thư mục cấu hình cách ly `~/.config/git-gui/gh` (quyền `0700`, không ảnh hưởng tới phiên `gh` trong terminal), tự đọc mã xác nhận một lần 8 ký tự (`XXXX-XXXX`), theo dõi khi người dùng hoàn tất xác nhận trên `https://github.com/login/device`, lấy thông tin tài khoản qua `gh api user` / `gh api user/emails` và đăng xuất sạch qua `gh auth logout`.
- **[GitHubApiClient.php](../backend/src/GitHub/GitHubApiClient.php)**: Hỗ trợ dự phòng cho máy chưa cài `gh` qua GitHub OAuth Device Flow (`POST /login/device/code`, `POST /login/oauth/access_token`, xử lý `authorization_pending`, `slow_down`, `expired_token`, `access_denied`) và xác thực Personal Access Token (`GET /user`, `GET /user/emails`) dùng `curl` hoặc HTTPS stream PHP.
- **[GitHubSessionStore.php](../backend/src/GitHub/GitHubSessionStore.php)**: Lưu phiên đăng nhập và trạng thái chờ xác nhận ngoài thư mục repository (`~/.config/git-gui/github-session.json` và `github-device.json`, quyền `0600` trên Unix). Chỉ trả về thông tin hồ sơ công khai, tuyệt đối không gửi token hay `device_code` về frontend.
- **[AuthenticateGitHub.php](../backend/src/GitHub/AuthenticateGitHub.php)** & **[GitHubException.php](../backend/src/GitHub/GitHubException.php)**: Điều phối các thao tác `status`, `startDeviceLogin`, `pollDeviceLogin`, `cancelDeviceLogin`, `login` (PAT), `logout` và tùy chọn đồng bộ `user.name`/`user.email` sang cấu hình Git toàn cục (vẫn cho đăng nhập thành công kèm gợi ý rõ ràng nếu email GitHub đang ở chế độ riêng tư).

## Mở rộng HTTP API và bảo mật

Đăng ký 6 endpoint mới trong [ApiController.php](../backend/src/Http/ApiController.php), bắt lỗi `GitHubException` tại [router.php](../backend/router.php) và bổ sung cấu hình `github_client_id` (đọc từ biến môi trường `GITHUB_CLIENT_ID`) trong [app.php](../backend/config/app.php):

- `GET /api/github/status` — Kiểm tra trạng thái đăng nhập, khả năng dùng `gh` (`cliAvailable`, `deviceFlowReady`) và phiên chờ xác nhận nếu có.
- `POST /api/github/device/start` — Khởi tạo đăng nhập trình duyệt (ưu tiên `gh`, dự phòng OAuth Device Flow) và trả về `userCode`, `verificationUri`, `expiresAt`, `interval`.
- `POST /api/github/device/poll` — Kiểm tra trạng thái xác nhận trên trình duyệt; khi hoàn tất sẽ lưu phiên, đồng bộ danh tính Git nếu được chọn và trả hồ sơ người dùng.
- `POST /api/github/device/cancel` — Hủy phiên chờ xác nhận và dừng tiến trình nền.
- `POST /api/github/login` — Đăng nhập dự phòng bằng Personal Access Token (`token`, `syncIdentity`).
- `POST /api/github/logout` — Đăng xuất khỏi GitHub và xóa sạch tệp phiên cục bộ.

Toàn bộ các endpoint đều đi qua `RequestGuard` (chặn Host/Origin ngoài máy cục bộ, yêu cầu `Content-Type: application/json` với `POST`).

## Giao diện đăng nhập và đăng xuất GitHub

- Bổ sung biểu tượng thứ 5 ngay bên dưới **Phân tích Codebase** trên thanh điều hướng (`data-side-tab="github"`, icon GitHub kèm chấm xanh `#badge-github` khi đã đăng nhập) và panel `#side-github` trong [workspace.php](../frontend/views/workspace.php), [style.css](../frontend/public/style.css), [app.js](../frontend/public/app.js) và [index.php](../frontend/public/index.php).
- Cài đặt luồng tương tác tại [manage-github.js](../frontend/public/github/manage-github.js):
  - Tự kiểm tra trạng thái đăng nhập khi mở ứng dụng và khi chuyển sang tab GitHub.
  - Khi máy có `gh`, ẩn hẳn ô nhập OAuth Client ID — bấm **Đăng nhập bằng trình duyệt** sẽ nhận ngay mã 8 ký tự, nút **Chép mã**, nút **Mở trình duyệt GitHub ↗** tới `https://github.com/login/device`, bộ đếm ngược, nút **Hủy đăng nhập** và tự động poll cho đến khi xác nhận xong.
  - Có ô tích **Đồng bộ tên & email sang Git config** (tự làm mới thông tin danh tính và trạng thái commit sau khi đồng bộ) và mục gấp dự phòng **Hoặc đăng nhập bằng Token (PAT)**.
  - Khi đã đăng nhập: hiển thị thẻ hồ sơ gồm avatar, tên, `@username`, email, liên kết hồ sơ GitHub, thời gian đăng nhập và nút **Đăng xuất**.
- Cập nhật [file-structure.md](../file-structure.md) và [PROGRESS.md](../PROGRESS.md).

## Kiểm thử

- Viết bộ kiểm thử tại [GitHubAuthTest.php](../backend/tests/GitHubAuthTest.php) gồm 7 ca test:
  - Luồng `gh auth login --web` đầu cuối bằng script giả lập (`startDeviceLogin`, `pollDeviceLogin`, `logout`, kiểm tra không lộ token và xóa `hosts.yml` sau đăng xuất).
  - Luồng OAuth Device Flow (`authorization_pending`, `slow_down` tăng chu kỳ poll, `authorized`, thiếu Client ID trả `400`, từ chối quyền trả `403`, hủy phiên trả `410`).
  - Luồng PAT (`status`, `login`, `logout`, kiểm tra quyền `0600` trên Unix, từ chối token rỗng/có khoảng trắng trả `400`, token hết hạn trả `401`).
  - Tùy chọn đồng bộ danh tính Git khi email GitHub riêng tư vẫn đăng nhập thành công và trả gợi ý hợp lệ.
  - Kiểm tra các endpoint trên `ApiController` và xác nhận trả `405` khi sai HTTP method.
- Kiểm tra thực tế `AuthenticateGitHub::status()` trong môi trường `nix develop` xác nhận phát hiện sẵn `gh` (`cliAvailable => true`, `deviceFlowReady => true`).
- Kiểm tra cú pháp PHP (`php -l`) trên toàn bộ tệp mới và sửa đổi, chạy bộ PHPUnit trên PHP 8.3.38 đạt **52 test và 359 assertion** (tất cả qua).
- Thao tác bấm **Authorize** thật trên trình duyệt và kiểm tra trực quan giao diện cuối cần xác nhận thêm trên trình duyệt người dùng.
