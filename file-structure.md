# Cấu trúc thư mục

```
Git-Gui/
├── .github/workflows/tests.yml   # CI: ubuntu + windows, PHP 8.2/8.3
├── config/app.php                # git_path, git_timeout
├── public/check.php              # trang kiểm tra git (đường dẫn, phiên bản, repo?)
├── src/Git/
│   ├── GitException.php          # lỗi khi không chạy được git
│   ├── GitResult.php             # stdout, stderr, exitCode
│   ├── GitLocator.php            # tìm git (config -> PATH), đọc phiên bản
│   └── GitRunner.php             # chạy lệnh git bằng proc_open, isRepository()
├── tests/
│   ├── GitLocatorTest.php
│   └── GitRunnerTest.php
├── .dockerignore
├── .gitignore
├── composer.json                 # PSR-4 "App\\" => src/, phpunit/phpunit
├── composer.lock                 # do composer install tạo, nên commit
├── Dockerfile                    # php:8.3-cli + git + composer
├── flake.nix                     # dev shell cho NixOS (nixos-24.11)
├── LICENSE                       # MIT
├── phpunit.xml.dist              # cấu hình PHPUnit
├── README.md
├── Linh-Report.md
└── file-structure.md
```

Thư mục `vendor/` do `composer install` sinh ra, không commit (nằm trong `.gitignore`).
`flake.lock` chưa có; chạy `nix flake lock` rồi commit.
