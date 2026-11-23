# Git GUI (PHP)

Công cụ GUI cho git, viết bằng PHP 8.2+ thuần (không framework). Chạy như web app local, về sau sẽ bọc thành app desktop cho Windows. Giấy phép MIT.

Hiện mới có khung dự án và lớp kết nối git (`src/Git`). Chưa có status/commit/log/diff.

## Cài đặt

### Windows
1. [Git for Windows](https://git-scm.com/download/win)
2. [PHP 8.2+](https://windows.php.net/download/) (thêm vào PATH)
3. [Composer](https://getcomposer.org/download/)
4. `composer install`

### NixOS / Nix
```
nix flake lock      # lần đầu, rồi commit flake.lock
nix develop
composer install
```
Dev shell dùng nixpkgs `nixos-24.11` (php83, composer, git).

## Chạy
```
php -S localhost:8000 -t frontend/public backend/router.php
```
Mở http://localhost:8000 để kiểm tra git.

Cấu hình trong `backend/config/app.php` (`git_path`, `git_timeout`).

## Test
```
vendor/bin/phpunit
```

## Docker
Image dựa trên `php:8.3-cli`, đã có git, Composer và thư viện. Chỉ chạy trên Linux, không thay cho việc kiểm tra trên Windows.
```
docker build -t git-gui .
docker run --rm -p 8000:8000 git-gui              # mở http://localhost:8000
docker run --rm git-gui vendor/bin/phpunit        # chạy test
docker run --rm -p 8000:8000 -v /đường/dẫn/repo:/repo git-gui   # mount repo của bạn
```
Nếu cổng 8000 đã bị chiếm, đổi thành `-p 8765:8000`. Image đặt `safe.directory '*'` để repo mount từ máy host không bị git chặn; xóa dòng đó trong `Dockerfile` nếu không muốn.
