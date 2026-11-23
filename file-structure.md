# Cấu trúc thư mục

```
Git-Gui/
├── backend/                      # chỉ lo logic
│   ├── config/app.php            # git_path, git_timeout
│   ├── router.php                # điểm vào: phục vụ /api/check (JSON), còn lại trả cho frontend
│   ├── src/Git/
│   │   ├── GitException.php      # lỗi khi không chạy được git
│   │   ├── GitResult.php         # stdout, stderr, exitCode
│   │   ├── GitLocator.php        # tìm git (config -> PATH), đọc phiên bản
│   │   └── GitRunner.php         # chạy lệnh git bằng proc_open, isRepository()
│   └── tests/
│       ├── GitLocatorTest.php
│       └── GitRunnerTest.php
├── frontend/                     # chỉ lo giao diện
│   └── public/
│       ├── index.html            # trang kiểm tra git
│       └── app.js                # gọi /api/check rồi hiển thị
├── .github/workflows/tests.yml   # CI: ubuntu + windows, PHP 8.2/8.3
├── .dockerignore
├── .gitignore
├── composer.json                 # PSR-4 "App\\" => backend/src/, phpunit/phpunit
├── composer.lock                 # do composer install tạo, nên commit
├── Dockerfile                    # php:8.3-cli + git + composer
├── flake.nix                     # dev shell cho NixOS (nixos-24.11)
├── LICENSE                       # MIT
├── phpunit.xml.dist              # cấu hình PHPUnit (backend/tests)
├── README.md
├── Linh-Report.md
└── file-structure.md
```

Frontend và backend giao tiếp qua HTTP/JSON (`GET /api/check`). Frontend không chứa PHP, backend không chứa HTML.
Thư mục `vendor/` do `composer install` sinh ra, không commit (nằm trong `.gitignore`).
`flake.lock` chưa có; chạy `nix flake lock` rồi commit.
