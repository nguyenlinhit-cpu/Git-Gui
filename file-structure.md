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
│   ├── src/Machine/              # thư mục trên máy
│   │   ├── Directories/          # liệt kê và kiểm tra thư mục được phép
│   │   └── FolderPicker/         # mở hộp thoại chọn thư mục của hệ điều hành
│   ├── src/CodebaseAnalysis/     # phân tích kiến trúc codebase (phẳng, không thư mục con)
│   ├── src/GitHub/               # đăng nhập/đăng xuất, liệt kê, clone và publish repo GitHub
│   ├── src/Git/                  # tìm và chạy Git, truy cập repo
│   │   ├── Setup/                # khởi tạo repo
│   │   ├── Identity/             # cấu hình danh tính Git
│   │   ├── WorkingTree/          # trạng thái và stage
│   │   ├── Commit/               # tạo commit
│   │   ├── History/              # xem danh sách commit
│   │   ├── Blame/                # xem ai sửa từng dòng và sửa trong commit nào
│   │   ├── Diff/                 # so sánh thay đổi
│   │   ├── Remote/               # đọc remote và đồng bộ fetch/pull/push
│   │   └── RepositoryFiles/      # duyệt và khôi phục tệp trong repo
│   └── tests/
│       ├── CodebaseAnalysisTest.php
│       ├── GitHubAuthTest.php
│       ├── GitHubRepositoriesTest.php
│       ├── GitLocatorTest.php
│       ├── GitRunnerTest.php
│       ├── GitCommandsTest.php
│       ├── SyncRemoteRepositoryTest.php
│       ├── DirectoryBrowserTest.php
│       └── HttpTest.php
├── frontend/                     
│   ├── views/                    # thanh mở repo, vùng làm việc, thanh trạng thái và hộp thoại
│   └── public/
│       ├── index.php             # ghép các vùng giao diện
│       ├── style.css             # màu sắc và trình bày
│       ├── app.js                # khởi động, điều hướng và gọi API
│       ├── repository/           # mở repo, chọn thư mục và danh tính
│       ├── changes/              # trạng thái, stage và commit
│       ├── history/              # lịch sử commit và so sánh
│       ├── files/                # cây tệp, mã nguồn, blame và khôi phục
│       ├── analysis/             # giao diện Codebase Constellation (phẳng, không thư mục con)
│       └── github/               # đăng nhập, clone/publish repo GitHub và đồng bộ remote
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

Http đọc tham số và trả JSON. Git xử lý thao tác Git và Machine xử lý thư mục trên máy.
Khi thêm API, đặt logic và kiểu kết quả trong nhóm tính năng tương ứng, sau đó thêm hàm vào ApiController và đăng ký đường dẫn trong ROUTES.
Frontend dùng `index.php` để phục vụ bố cục trang. Backend trả JSON cho API.
Thư mục `vendor/` do `composer install` sinh ra, không commit (nằm trong `.gitignore`).
`flake.lock` chưa có; chạy `nix flake lock` rồi commit.
