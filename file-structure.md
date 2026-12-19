# Cấu trúc thư mục

```
Git-Gui/
├── backend/                      
│   ├── config/app.php            # git_path, git_timeout, allowed_roots, allowed_hosts
│   ├── router.php                # điểm vào (~50 dòng): chặn request lạ, gọi ApiController, trả JSON
│   ├── src/Http/                 # giao tiếp với frontend (không chứa logic git/thư mục)
│   │   ├── ApiController.php     # mỗi API một hàm: /api/check, browse, init, identity, status,
│   │   │                         # add, commit, log, diff, blame
│   │   ├── Request.php           # đọc method, header, query, body JSON
│   │   ├── RequestGuard.php      # chặn Host/Origin lạ, POST không phải JSON
│   │   ├── JsonResponse.php      # gửi JSON
│   │   └── HttpException.php     # lỗi request kèm mã HTTP (400, 403, 405, 415)
│   ├── src/Fs/                   # hệ thống file
│   │   ├── PathGuard.php         # giới hạn thao tác trong allowed_roots
│   │   └── DirectoryBrowser.php  # liệt kê thư mục con cho nút "Chọn thư mục"
│   ├── src/Git/                  # lớp nền chạy git
│   │   ├── GitException.php      # lỗi khi không chạy được git
│   │   ├── GitResult.php         # stdout, stderr, exitCode
│   │   ├── GitLocator.php        # tìm git (config -> PATH)
│   │   ├── GitRunner.php         # chạy lệnh git bằng proc_open, isRepository()
│   │   ├── GitRepository.php     # repo cố định + run()/runOrFail()
│   │   ├── Commands/             # mỗi lệnh git một class
│   │   │   ├── IdentityCommand.php   # đọc/ghi user.name, user.email (bắt buộc trước commit)
│   │   │   ├── InitCommand.php       # git init (+ git add . nếu chọn)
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
│       ├── GitCommandsTest.php
│       ├── DirectoryBrowserTest.php
│       └── HttpTest.php
├── frontend/                     
│   └── public/
│       ├── index.html            # chọn thư mục, init, commit, log, diff, blame, danh tính git
│       └── app.js                # gọi các /api/* rồi hiển thị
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

Frontend và backend giao tiếp qua HTTP/JSON (các endpoint `/api/*` liệt kê trong `ApiController::ROUTES`).

Phân chia trong backend: `Http` chỉ đọc tham số và trả JSON → gọi `Git/Commands` (lệnh git) và `Fs` (thư mục, đường dẫn).
Thêm API mới: viết logic trong `Commands` hoặc `Fs`, thêm một hàm vào `ApiController` và một dòng vào `ROUTES`.
Frontend không chứa PHP, backend không chứa HTML.
Thư mục `vendor/` do `composer install` sinh ra, không commit (nằm trong `.gitignore`).
`flake.lock` chưa có; chạy `nix flake lock` rồi commit.




