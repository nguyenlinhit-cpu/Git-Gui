# Cấu trúc thư mục

```
Git-Gui/
├── backend/                      
│   ├── config/app.php            # git_path, git_timeout, allowed_roots
│   ├── router.php                # /api/check, /api/status, /api/add, /api/commit,
│   │                             # /api/log, /api/diff, /api/blame
│   ├── src/Git/
│   │   ├── GitException.php      # lỗi khi không chạy được git
│   │   ├── GitResult.php         # stdout, stderr, exitCode
│   │   ├── GitLocator.php        # tìm git (config -> PATH)
│   │   ├── GitRunner.php         # chạy lệnh git bằng proc_open, isRepository()
│   │   ├── GitRepository.php     # repo cố định + run()/runOrFail()
│   │   ├── Commands/
│   │   │   ├── StatusCommand.php
│   │   │   ├── AddCommand.php
│   │   │   ├── CommitCommand.php
│   │   │   ├── LogCommand.php
│   │   │   ├── DiffCommand.php
│   │   │   └── BlameCommand.php
│   │   └── Dto/
│   │       ├── StatusEntry.php
│   │       ├── StatusResult.php
│   │       ├── CommitResult.php
│   │       ├── LogEntry.php
│   │       ├── DiffFile.php
│   │       ├── DiffResult.php
│   │       └── BlameLine.php
│   └── tests/
│       ├── GitLocatorTest.php
│       ├── GitRunnerTest.php
│       └── GitCommandsTest.php
├── frontend/                     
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
├── report.vy.md                  # báo cáo phần logic backend đã làm
└── file-structure.md
```

Frontend và backend giao tiếp qua HTTP/JSON: `GET /api/check` và các endpoint status/add/commit/log/diff/blame.
Frontend không chứa PHP, backend không chứa HTML.
Thư mục `vendor/` do `composer install` sinh ra, không commit (nằm trong `.gitignore`).
`flake.lock` chưa có; chạy `nix flake lock` rồi commit.
