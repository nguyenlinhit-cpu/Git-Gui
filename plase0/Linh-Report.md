# Báo cáo công việc

## Đã làm
- Dựng khung dự án PHP 8.2+ không framework, giấy phép MIT.
- Lớp kết nối git trong `src/Git`:
  - `GitResult`, `GitException`: kết quả và lỗi.
  - `GitLocator`: tìm git theo thứ tự config rồi PATH (thử chạy `git --version`), ném lỗi tiếng Việt kèm hướng dẫn cài. Đọc phiên bản dạng `2.43.0`.
  - `GitRunner`: `proc_open` với tham số dạng mảng, đặt `LC_ALL=C` và `GIT_TERMINAL_PROMPT=0`, có timeout (kill tiến trình rồi ném lỗi), chuẩn hóa `\r\n` thành `\n`, có `isRepository()`.
- `backend/config/app.php`; API `/api/check` trong `backend/router.php`; giao diện kiểm tra git ở `frontend/public` (HTML + JS, dùng `textContent` nên đầu ra được escape).
- Tách cấu trúc: `backend/` chỉ lo logic (src, config, tests, router), `frontend/` chỉ lo giao diện, không chứa PHP; hai bên nói chuyện qua JSON.
- 4 test PHPUnit (repo tạm tự tạo, tự dọn): tìm git và phiên bản, config sai đường dẫn, `isRepository` đúng/sai, timeout.
- CI GitHub Actions: ubuntu/windows x PHP 8.2/8.3.
- `flake.nix` (nixos-24.11), `.gitignore`, `LICENSE`, `README.md`.
- `Dockerfile` và `.dockerignore`; image `git-gui` đã build được.
- Đã test flake.lock và niv dev
- Đã ghi tên  LICENSE vào giấy phép
- 

## Kết quả kiểm tra
- `vendor/bin/phpunit` trên máy này (Linux, PHP 8.5.12): OK, 4 test, 7 assertion.
- Trong container Docker (PHP 8.3, git 2.47.3): OK, 4 test, 7 assertion; trang kiểm tra git qua HTTP trả đúng thông tin (đo trước khi tách frontend/backend).

## Quyết định ngoài yêu cầu
- Windows ghi stdout/stderr ra file tạm vì không đọc pipe không chặn được; Linux dùng pipe không chặn.
- Test timeout dùng alias `!sleep 10`, timeout 1 giây (kiểu `int`).

## Chưa kiểm chứng / còn lại
- Chưa chạy trên Windows; nhánh file tạm chưa có gì kiểm chứng.
- Chưa chạy PHP 8.2/8.3 ngoài Docker, chưa chạy CI thật.
- Trong Docker, trang kiểm tra báo thư mục `/app` (không phải repo của bạn); mount repo chưa có tác dụng cho tới khi có chỗ chọn đường dẫn repo.
- Sau khi tách frontend/backend: phpunit OK (4 test) và `/api/check`, `/`, `/app.js` trả đúng bằng `php -S` trên máy; chưa build lại Docker image.
- Chưa làm status, commit, log, diff (theo yêu cầu).
