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
```bash
nix flake lock      # lần đầu, rồi commit flake.lock
nix develop
composer install
```
Dev shell dùng nixpkgs `nixos-26.11` đã khóa trong `flake.lock` (PHP 8.3, Composer, Git, Zenity).

Trên Linux, chạy PHP từ terminal trong phiên đồ họa để nút **Chọn thư mục…** mở hộp thoại hệ điều hành. Nếu không dùng Nix, cài Zenity hoặc KDialog. Ứng dụng mở hộp thoại trên web khi thiếu công cụ hoặc Zenity không kết nối được với phiên đồ họa. Cấu hình Docker Compose dùng hộp thoại trên web. Windows dùng Explorer qua PowerShell, macOS dùng hộp thoại Finder.

## Chạy
```
php -S localhost:8000 -t frontend/public backend/router.php
```
Mở http://localhost:8000 để kiểm tra git.

Cấu hình trong `backend/config/app.php` (`git_path`, `git_timeout`, `allowed_roots`).

Mặc định chọn được mọi thư mục trong thư mục dự án và thư mục home (`~`, trên Windows là `%USERPROFILE%`). Muốn dùng thư mục khác (ổ đĩa khác, hoặc `/` cho toàn máy), thêm vào biến môi trường `GIT_GUI_ALLOWED_ROOTS` (nhiều thư mục cách nhau bằng `:`, trên Windows dùng `;`):
```
GIT_GUI_ALLOWED_ROOTS=/ php -S localhost:8000 -t frontend/public backend/router.php
```
Để an toàn, API chỉ nhận request mở bằng `http://localhost` (hoặc `127.0.0.1`), và chặn request do trang web khác gửi tới.
Trên trang web, bấm **Chọn thư mục…** để duyệt và chọn thư mục (chỉ trong các thư mục được phép; thư mục đã là repo có nhãn "(repo)"), hoặc nhập đường dẫn rồi bấm **Kiểm tra**. Nếu chưa phải repo sẽ có nút **Khởi tạo repo**; mặc định tick sẵn "Add tất cả file sau khi tạo" nên tạo xong sẽ chạy luôn `git add .` (bỏ tick nếu không muốn). Qua API: `POST /api/init` với `{"cwd": "...", "addAll": true}`.

Khi thư mục đã là repo, mục **Commit** hiện danh sách file đã add, nút **Add tất cả (git add .)**, ô nhập nội dung và nút **Commit**. Nút Commit chỉ bấm được khi đã có tên/email git, có file đã add và đã nhập nội dung.

Mục **Lịch sử commit** có nút **Xem lịch sử (git log)**: hiện mã, nội dung, tác giả, thời gian của từng commit (mới nhất trước), mỗi lần 20 commit, bấm **Xem thêm** để tải tiếp. Bấm vào một commit để xem diff của nó.

Mục **Diff** xem thay đổi chưa add, đã add, hoặc giữa 2 commit (có thể lọc theo file); dòng thêm tô xanh, dòng xoá tô đỏ. Mỗi file trong diff có nút **Blame**.

Bản so sánh nhiều tệp hoặc quá dài tự thu gọn các tệp vượt mức hiển thị ban đầu. Bấm tiêu đề tệp để mở, rồi **Xem tiếp** để đọc thêm 200 hàng mỗi lần; không cắt bỏ nội dung diff. Phần diff tải theo trang giữ văn bản thuần và cuộn ngang cho dòng dài để giao diện phản hồi tốt hơn. Các vùng mã quá lớn hoặc có dòng trên 2.000 ký tự được hiển thị dạng văn bản đã escape thay vì tô cú pháp.

Mục **Blame** nhập đường dẫn file trong repo (có thể giới hạn khoảng dòng) để xem từng dòng do commit nào, ai viết, lúc nào; dòng chưa commit tô vàng.

Trước khi commit phải có tên và email git. Nhập ở mục **Danh tính git** trên trang web (lưu bằng `git config --global`), hoặc gọi API:
```
curl -X POST localhost:8000/api/identity -H 'Content-Type: application/json' \
  -d '{"name":"Tên của bạn","email":"email@cua-ban"}'
```
Nếu chưa có, `/api/commit` sẽ báo lỗi "Chưa cấu hình user.name và user.email".

Trong tab **Khôi phục**, chọn **Nhiều tệp**, chọn commit đích rồi tích các tệp hoặc thư mục. Tích thư mục sẽ chọn các tệp Git đang theo dõi trong thư mục đó. Hộp xác nhận liệt kê các tệp sẽ khôi phục. Nếu một tệp đã chọn có thay đổi chưa commit hoặc không tồn tại ở commit đích, yêu cầu sẽ bị từ chối.

## Ứng dụng desktop Tauri trên Linux x86_64

Ứng dụng mở giao diện trong WebViewGTK và tự chạy backend PHP trên một cổng riêng ở `127.0.0.1`. Khi thoát ứng dụng, backend được dừng. Bản desktop dùng Git trên máy. Tính năng chọn thư mục dùng Zenity hoặc KDialog khi có sẵn. Trên Linux, tác vụ dài như Push không chặn các yêu cầu đọc khác. Mỗi lần chỉ chạy một thao tác thay đổi dữ liệu; thao tác ghi đồng thời sẽ báo bận để tránh xung đột Git.

Nút **Mở trình duyệt GitHub** mở trang xác nhận bằng trình duyệt mặc định. Trên Linux cần lệnh `gio` (Debian/Ubuntu: `libglib2.0-bin`); gói Nix đã kèm lệnh này. Nếu không mở được, ứng dụng báo lỗi; bạn có thể tự mở `https://github.com/login/device` và nhập mã đang hiển thị.

Để build, chuẩn bị Rust 1.92 trở lên, PHP CLI 8.2 trở lên, Composer và các thư viện phát triển Linux của Tauri. Trên Debian hoặc Ubuntu, làm theo [danh sách gói Tauri](https://v2.tauri.app/start/prerequisites/#linux). Chọn PHP executable của bản phân phối đích, hoặc đặt `PHP_EXECUTABLE` trỏ tới executable phù hợp nếu `php` trong PATH là wrapper.

```bash
bash desktop/package-linux.sh
tar -xzf dist/git-gui-linux-x86_64.tar.gz
./git-gui-linux-x86_64/git-gui-desktop
```

Gói tar kèm PHP CLI với `filter`, `ctype`, `curl`, `openssl`, mã frontend/backend và Composer autoload dành cho production. Sau khi giải nén, kiểm tra runtime bằng `bash desktop/tests/check-package-runtime.sh /đường/dẫn/git-gui-linux-x86_64`. Máy chạy cần Git, phiên đồ họa, WebKitGTK 4.1, GTK 3 và các thư viện hệ thống tương thích với máy build. Bản build trên NixOS sử dụng các thư viện Nix đã được liên kết, nên hãy build trên bản phân phối cần phát hành. Dùng `bash desktop/package-linux.sh --debug` để tạo bản kiểm thử nhanh.

### XAMPP (Windows)
1. Cài [XAMPP](https://www.apachefriends.org/) (chọn bản PHP 8.2+) và [Git for Windows](https://git-scm.com/download/win).
2. Cài [Composer](https://getcomposer.org/download/) (khi cài chọn `C:\xampp\php\php.exe`), rồi chạy `composer install` trong thư mục dự án.
3. Có 2 cách chạy:
   - **Dùng PHP tích hợp (nhanh nhất, không cần bật Apache):**
     Mở PowerShell tại thư mục dự án:
     ```powershell
     C:\xampp\php\php.exe -S localhost:8000 -t frontend/public backend/router.php
     ```
     Mở http://localhost:8000.
   - **Dùng Apache của XAMPP:**
     Copy hoặc symlink thư mục dự án vào `C:\xampp\htdocs\git-gui`, mở **XAMPP Control Panel** và bấm **Start** ở dòng **Apache**, sau đó mở:
     `http://localhost/git-gui/frontend/public/`
     *(Nếu dùng Apache, các route `/api/...` cần rewrite về `backend/router.php` hoặc dùng VirtualHost trỏ DocumentRoot tới `frontend/public`.)*

## Test
```
vendor/bin/phpunit
node --test frontend/tests/*.cjs
npm --prefix desktop-electron test
```

Kiểm thử thao tác Git local, duyệt thư mục và Analysis bằng Firefox thật trên repository tạm (cần Firefox và PHP trong `PATH`):

```
python3 frontend/tests/browser/check-workspace.py
```

Có thể đặt `PHP_EXECUTABLE` nếu PHP không nằm trong `PATH`. Bài test tự tạo profile Firefox, cấu hình Git và repository riêng; kiểm tra init/stage/commit, sửa và lưu file, diff/history/blame, xác nhận/hủy restore, chọn thư mục, Analysis và bản xuất HTML offline.

## Cấu trúc mã nguồn

`backend/src/` chia thành `Git/`, `GitHub/`, `CodeAnalysis/`, `Machine/` và `Http/`. Trong mỗi domain, các nhóm con đi theo chức năng: Git có WorkingTree, History, RepositoryFiles…; GitHub có Auth, Api, Repository, Branches, Issues, Forks…; CodeAnalysis có Scan, References, Sql, Graph và Export. Phần đọc repository GitHub có lớp `DataAccess/` riêng.

`backend/src/Http/` chỉ xử lý HTTP: `Git/`, `GitHub/`, `CodeAnalysis/`, `Machine/` chứa các controller theo chức năng. `ApiController` giữ bảng route và giao diện gọi chung, `ApiContext` giữ phụ thuộc của một request; Request, RequestGuard, JsonResponse và HttpException dùng chung. URL `/api/...` giữ nguyên.

`frontend/public/` và `frontend/views/` cùng chia theo `git/`, `github/`, `code-analysis/`, `machine/`, `shared/`. JS/CSS và view thuộc domain tương ứng; shared chứa khung ứng dụng, điều hướng, bộ icon và thư viện tô màu dùng chung. Trang chính vẫn là `frontend/public/index.php`; Analysis nằm tại `code-analysis/index.html`. Khi thêm script cổ điển, giữ thứ tự `defer` trong trang chính vì các nhóm vẫn dùng giao diện hàm/trạng thái hiện có.

Chỉnh sửa mã nguồn tại `backend/` và `frontend/`. Các bản trong `git-gui-linux-x86_64/app/` và `dist/` là bản đóng gói, cần đồng bộ hoặc build lại sau thay đổi.

## Docker
Image dựa trên `php:8.3-cli`, đã cài sẵn `git`, `gh` (GitHub CLI), `Composer`, cấu hình `post_max_size = 40M` cho tính năng Phân tích Codebase và đầy đủ thư viện (không cần cài PHP hay `gh` trên máy). Chỉ chạy trên Linux containers, không thay cho việc kiểm tra bản desktop Windows.

### Cách chuẩn: Docker Compose
```
export HOST_UID=$(id -u) HOST_GID=$(id -g)
REPO_PATH=/đường/dẫn/repo docker compose up --build -d   # bỏ REPO_PATH thì mount thư mục hiện tại
```
Mở http://localhost:8000 (hoặc đổi cổng bằng `PORT=8765`). Trên trang web, repo của bạn nằm ở **`/repo`** (nhập `/repo` rồi bấm **Kiểm tra**).

- `HOST_UID`/`HOST_GID`: container chạy bằng user của bạn, nên file git tạo ra (`.git`, commit…) thuộc về bạn chứ không phải root. Không đặt thì mặc định `1000:1000`.
- Tên/email git (mục **Danh tính git**) và phiên đăng nhập GitHub (`/config/.config/git-gui/`) lưu trong volume `git-config`, không mất khi tạo lại container.
- Đăng nhập GitHub qua trình duyệt dùng sẵn `gh` bên trong container (không cần đặt `GITHUB_CLIENT_ID`; nếu muốn dùng OAuth App riêng thì truyền thêm `GITHUB_CLIENT_ID=...`).
- **Tìm repo** focus ô tìm kiếm duy nhất cạnh bộ lọc Public/Private trên thanh danh sách: nhập tên repo, username, `owner/repo`, `@username` hoặc link `github.com/owner[/repo]` (hỗ trợ đuôi `.git`). Ô này vừa lọc danh sách đang xem vừa hiện gợi ý Repo/Tài khoản/Tổ chức từ GitHub; chọn bằng chuột hoặc phím ↑/↓ rồi Enter, hoặc dán link rồi bấm **Tìm**. Link không bị dùng làm từ khóa lọc danh sách local. Link hoặc `owner/repo` mở trang repo hiện có; username/link tài khoản mở hồ sơ và danh sách repo công khai của họ với Tải thêm, lọc danh sách đã tải và **Repo của tôi** để quay về. Nếu tên trùng nhiều repo/tài khoản, chọn đúng mục trong gợi ý. Kết quả tìm kiếm tuân theo quyền truy cập và giới hạn API GitHub; danh sách repo của tài khoản khác chỉ liệt kê repo công khai.
- Trang chi tiết repo GitHub có hai tab tài liệu riêng **README** và **Giấy phép**. Chọn tab Giấy phép để đọc tệp license theo nhánh hiện tại; tab sẽ bị vô hiệu hóa nếu repo không có tệp tương ứng.
- Các hộp chọn nhánh trong chi tiết repo và màn hình Push có ô tìm kiếm. Gõ tên hoặc một phần tên (có thể không dấu), rồi chọn kết quả hoặc nhấn Enter; Escape đóng danh sách.
- Khi xem repo thuộc tài khoản khác, sidebar chỉ có **Issue** và **Fork**; repo có owner trùng tài khoản đang đăng nhập giữ **Push / Branch / Issue / Manage**. **Fork** mở form chọn tài khoản cá nhân hoặc tổ chức đang là thành viên, tên repo, mô tả và **Copy the default branch only** (bỏ chọn để lấy tất cả nhánh). **Create fork** tạo fork trên GitHub; ứng dụng đợi nhánh fork sẵn sàng rồi mở trang repo mới. Nếu GitHub xử lý lâu hoặc kiểm tra trạng thái lỗi, dùng **Kiểm tra lại fork**, không cần tạo lại. Nếu đích đã là fork đúng nguồn, ứng dụng mở fork đó và giữ mô tả hiện tại; repo trùng tên khác nguồn sẽ báo lỗi. Nếu fork đã tạo nhưng cập nhật mô tả lỗi, thông báo vẫn giữ đường dẫn mở fork. Thiếu quyền đọc tổ chức vẫn có thể chọn tài khoản cá nhân; quyền tạo repo, chính sách fork private/tổ chức và quyền token do GitHub kiểm tra.
- **History** trên thanh commit mở trang **Commits** trong ứng dụng, theo nhánh/thư mục đang xem. Có chọn nhánh với tìm kiếm, **All users**, **All time** hoặc khoảng ngày tùy chọn; commit nhóm theo ngày, có avatar/tác giả/thời gian, badge **Verified** theo chữ ký GitHub, SHA và nút chép đầy đủ SHA. Checks tải cho các dòng đang hiển thị, tối đa ba yêu cầu đồng thời; bấm số checks để xem chi tiết/thử lại, API thiếu quyền sẽ báo kết quả chưa đầy đủ. Bấm tiêu đề/SHA/nút ‹› để mở trang **Commit** với SHA, tác giả/checks, message, nhánh đang xem, parent và thống kê thay đổi. Bên trái có cây tệp và bộ lọc đường dẫn/loại thay đổi; bên phải là diff hai cột, có chuyển unified, wrap lines, tìm mã (Enter/Find, trước/sau, Match case) trong patch đã tải và chép SHA/đường dẫn. Diff lớn hoặc sau 20 tệp được thu gọn; Load diff hoặc kết quả tìm kiếm sẽ mở nội dung đã tải. Tệp nhị phân/lớn không có patch sẽ báo rõ. **Browse files** mở cây repo đúng SHA; nút xem từng tệp cũng giữ đúng SHA, riêng tệp đã xóa đọc từ parent. Có Load more/retry cho lịch sử và tệp commit (GitHub giới hạn 3.000 tệp); phân trang lịch sử ghim theo đầu nhánh trước khi lọc để giữ đủ commit từ các nhánh đã merge. Nút **← Repository** quay lại repo; không cần clone hoặc mở GitHub ngoài ứng dụng.
- **Issue**: mở danh sách issue của repo GitHub với tìm kiếm, Open/Closed, bộ lọc tác giả/label/assignee/type, sắp xếp và phân trang. **New issue** có tiêu đề, mô tả Markdown, thanh định dạng Write/Preview, chọn label/assignee/type và **Create more**. Nút **Status** cạnh Title chọn Draft, Backlog, Todo, In progress hoặc In review khi tạo issue (mặc định Backlog), theo trạng thái repo hỗ trợ và quyền ghi. Các lựa chọn lấy từ repo thật; Type chỉ hiện nếu repo hỗ trợ. Bấm một issue để xem nội dung, lịch sử giao việc/đóng/mở lại và bình luận; có Load more và thử lại khi tải lịch sử lỗi. Ô **Add a comment** hỗ trợ Markdown Write/Preview, Ctrl+Enter, giữ draft khi gửi lỗi và chặn gửi lặp. Có thể sửa hoặc đóng/mở lại khi có quyền. Với chủ repo, mũi tên cạnh **Close issue** mở menu Draft/Backlog/Todo/In progress/In review và nhóm **Close issue as**: Done, Not planned, Duplicate; Done/Not planned chọn cách đóng cho nút chính, Duplicate yêu cầu số issue gốc trong cùng repo. Quyền và trạng thái được kiểm tra lại ở backend. Sidebar chi tiết chỉ hiện khi tài khoản đăng nhập trùng owner của repo (không hiện với tác giả issue hay cộng tác viên/admin khác); gồm Assignees, Labels, Type và Participants; không có các mục chỉ dẫn ra GitHub hoặc Projects/Milestone. Bấm cả tên mục hoặc bánh răng Assignees/Labels/Type để mở form chỉnh sửa và focus ô tìm kiếm; nếu đang lưu hoặc không có quyền, sidebar hiển thị lý do khóa. Backend trả quyền hiển thị sidebar và kiểm tra quyền bình luận, trạng thái archived/locked; GitHub vẫn có thể từ chối theo policy của repo. Preview dùng GitHub GFM trong iframe cách ly; lỗi gửi giữ nguyên bản nháp. Tìm kiếm GitHub có thể cần thời gian cập nhật issue vừa tạo và giới hạn 1.000 kết quả; thu hẹp bộ lọc nếu cần.
- Trong **Issue → Labels**, tìm label, xem Active/Archived, tạo/sửa tên, mô tả, màu hoặc archive/unarchive. Xóa label có xác nhận vì label cũng sẽ bị gỡ khỏi các issue/pull request đang dùng. Tạo issue cơ bản dùng quyền đọc repo; đặt metadata và quản lý label cần quyền tương ứng trên GitHub. Repository archived hoặc chưa bật Issues sẽ báo rõ. Tài liệu API: [Issues](https://docs.github.com/en/rest/issues/issues), [Labels](https://docs.github.com/en/rest/issues/labels), [Issue Types](https://docs.github.com/en/rest/repos/issue-types), [Markdown](https://docs.github.com/en/rest/markdown/markdown).
- **Branch**: trong repo GitHub, mở danh sách nhánh để **Tạo nhánh** từ một nhánh gốc, **Gộp nhánh** bằng cách chọn rõ nguồn → đích, hoặc **Đổi tên / Xóa / Đặt làm mặc định** từng nhánh. Đặt nhánh mặc định có xác nhận và cần quyền admin; nhãn mặc định cùng các nút thao tác sẽ cập nhật sau khi đổi thành công. Các ô chọn và danh sách có tìm kiếm. Gộp, đổi tên và xóa có bước xác nhận; quyền ghi và quy tắc bảo vệ trên GitHub vẫn được áp dụng. Không xóa nhánh mặc định/được bảo vệ; đổi tên các nhánh này cần quyền admin. Lỗi gộp do xung đột hoặc lịch sử không tương thích sẽ được báo để xử lý. Thao tác chỉ áp dụng trên GitHub, không tự đổi tên/xóa/gộp nhánh trên máy. API theo [tài liệu GitHub Branches](https://docs.github.com/en/rest/branches/branches) và [Git references](https://docs.github.com/en/rest/git/refs).
- Trong tab GitHub, bấm **Tạo repo** để mở form tạo repository ngay trong ứng dụng. Owner là tài khoản đang đăng nhập; hỗ trợ Public/Private, README, mẫu `.gitignore`, license và SHA-1/SHA-256 (Preview). Bấm **Create repository** sẽ tạo repo thật và mở trang chi tiết. Phiên đăng nhập cần quyền tạo repository (`public_repo` hoặc `repo` với token classic); nếu bị từ chối, cấp quyền phù hợp rồi đăng nhập lại. Tham số theo [GitHub REST API](https://docs.github.com/en/rest/repos/repos#create-a-repository-for-the-authenticated-user).
- Danh sách repository gồm repo của bạn, repo được thêm làm collaborator và repo được cấp quyền qua tổ chức. Cần chấp nhận lời mời trước khi repo cộng tác xuất hiện.
- Đăng nhập trình duyệt yêu cầu thêm quyền `workflow` để gửi `.github/workflows/*`. Với phiên đăng nhập cũ, đăng xuất và đăng nhập lại để cấp quyền mới; token classic tự nhập cần có scope `workflow` khi gửi các tệp này.
- **Push**: cộng tác viên có quyền Write hoặc Admin cũng được push; repo chỉ đọc, archived hoặc disabled không hiện nút Push. Mở repo đích trong tab GitHub rồi bấm **Push** kể cả khi chưa mở repo trên máy. Chọn **Thư mục Git nguồn** riêng hoặc dùng thư mục đang mở; nội dung gửi lấy từ commit trong thư mục nguồn. Không yêu cầu remote nguồn khớp repo đích và không đổi cấu hình remote. Chọn nhánh đích để tải bản xem trước. Dưới nội dung commit gần nhất có **1 tệp / Toàn bộ tệp / Nhiều tệp**; chế độ nhiều tệp hiển thị cây tích chọn, tích thư mục chọn toàn bộ bên trong và vẫn bỏ tích từng tệp được. Danh sách lấy nội dung đã commit và so sánh với đúng nhánh đích, nên cùng bộ code có thể gửi sang nhiều nhánh. Nút Push vẫn mở được khi nhánh hiện tại đã đồng bộ để chọn nhánh khác; nút gửi trong form chỉ bật khi có tệp khác biệt được chọn. Bạn có thể sửa nội dung commit trước khi gửi. Ứng dụng tạo commit riêng trên nhánh đích từ đúng các tệp được chọn, giữ nguyên commit, index và nội dung chưa commit trên máy; không đẩy nguyên lịch sử nguồn và không force push. Không yêu cầu lịch sử chung giữa repo trên máy và nhánh đích. Tệp được chọn thay nội dung cùng đường dẫn trên nhánh đích; các tệp không chọn và lịch sử nhánh đích được giữ nguyên. Nếu nhánh đích thay đổi sau bản xem trước, ứng dụng yêu cầu tải lại để xác nhận trước khi gửi. Sau khi gửi một phần, lịch sử nhánh đích khác với nhánh trên máy nhưng vẫn có thể tiếp tục gửi tệp qua màn hình này.
- **Manage → Collaborators**: tài khoản chủ repo có quyền admin có thể xem thành viên và lời mời chờ, mời bằng GitHub username với quyền **Write**, gỡ quyền trực tiếp hoặc hủy lời mời sau khi xác nhận. Người được mời cần chấp nhận lời mời; không cho gỡ owner hoặc chính tài khoản đang đăng nhập. Repo archived chỉ cho xem. Gỡ quyền trực tiếp không loại bỏ quyền được cấp qua team/tổ chức.
- Muốn đổi repo: `docker compose down` rồi chạy lại lệnh trên với `REPO_PATH` khác.

Lệnh hay dùng:
```
docker compose logs -f                          # xem log
docker compose down                             # tắt
docker compose down -v                          # tắt và xoá luôn tên/email git đã lưu
docker compose run --rm git-gui vendor/bin/phpunit   # chạy test trong container
```

### Không dùng Compose
```
docker build -t git-gui .
docker run --rm -p 127.0.0.1:8000:8000 --user $(id -u):$(id -g) \
  -v /đường/dẫn/repo:/repo git-gui
```
Cách này không lưu tên/email git giữa các lần chạy.

### Docker Desktop trên Windows (PowerShell)
Cài [Docker Desktop](https://www.docker.com/products/docker-desktop/) và bật chế độ Linux containers (WSL 2). Mở PowerShell tại thư mục dự án:
```powershell
$env:REPO_PATH="C:\duong\dan\den\repo"   # bỏ dòng này thì mount thư mục hiện tại
docker compose up --build -d
```
Mở http://localhost:8000. Trên trang web, repo của bạn nằm ở **`/repo`** (nhập `/repo` rồi bấm **Kiểm tra**).

Không dùng `HOST_UID`/`HOST_GID` trên Windows (Compose tự dùng mặc định `1000:1000`). Nếu dùng CMD thay vì PowerShell:
```cmd
set REPO_PATH=C:\duong\dan\den\repo
docker compose up --build -d
```

Không dùng Compose (PowerShell):
```powershell
docker build -t git-gui .
docker run --rm -p 127.0.0.1:8000:8000 -v "C:\duong\dan\den\repo:/repo" git-gui
```

### Lưu ý
- Luôn để `127.0.0.1:` trước cổng: API chạy lệnh git, không nên mở cho máy khác trong mạng. Nếu cổng 8000 đã bị chiếm, đổi thành `127.0.0.1:8765:8000`.
- Phải mở bằng `http://localhost` hoặc `http://127.0.0.1`, mở bằng IP khác sẽ bị chặn.
- Image đặt `safe.directory '*'` để repo mount từ máy host không bị git chặn; xóa dòng đó trong `Dockerfile` nếu không muốn.

### Cài gói desktop bằng Nix

```bash
nix build 'path:.#default' --out-link dist/git-gui-nix
nix profile install 'path:.#default'
git-gui
# Hoặc chạy ngay, không thêm vào profile:
nix run 'path:.#default'
```

Gói kèm PHP và các extension, Composer autoload production, Git, GitHub CLI (`gh`), Zenity và runtime GTK/WebKitGTK. Khi chạy, ứng dụng ưu tiên dùng `git` và `gh` đã có sẵn trong `PATH` của máy người dùng; nếu máy chưa cài (hoặc không có trong `PATH`), ứng dụng tự động dùng bản `git` và `gh` đóng gói sẵn bên trong. Có mục **Git GUI** trong menu ứng dụng. Không cần chạy `composer install` sau khi cài. Chạy từ phiên đồ họa Linux của bạn.

Nếu nhận bộ file đóng gói sẵn trong `dist`, xem `INSTALL.md` đi kèm: Docker dùng `docker load`; Nix dùng bản export closure rồi cài store path. Bản xuất hiện tại dành cho **Linux x86_64**. Closure chứa runtime của gói, không chứa phiên đăng nhập của người build.

### Build desktop trong NixOS

```bash
nix develop 'path:.'
bash desktop/package-linux.sh
tar -xzf dist/git-gui-linux-x86_64.tar.gz -C /tmp
/tmp/git-gui-linux-x86_64/git-gui-desktop
```

Flake khóa nixpkgs theo revision NixOS 26.11 từ cấu hình máy hiện tại, cung cấp Rust, Cargo, PHP, Composer, GTK 3, WebKitGTK 4.1 và Zenity. Chạy các lệnh trong terminal của phiên đồ họa để ứng dụng kết nối được màn hình.

Desktop ưu tiên Git trong PATH của máy người dùng. Khi không chạy được Git đó, ứng dụng dùng bản Git đi kèm trong runtime/git, gồm executable, lệnh hỗ trợ và templates. Ứng dụng không cài Git vào hệ thống. Git đi kèm vẫn cần các thư viện động tương thích với môi trường build.

Gói desktop cũng kèm Zenity để nút Chọn thư mục tìm được công cụ hộp thoại khi chạy ngoài dev shell. Bước đóng gói cần zenity trong PATH (đã có trong nix develop).

## Ứng dụng desktop Electron (PHP nhúng)

Thư mục `desktop-electron/` đóng gói Git GUI bằng Electron (giữ nguyên bản Tauri ở `src-tauri/`), tự khởi chạy backend PHP cục bộ qua `desktop/router.php` với token phiên gắn ở tầng mạng Electron (`onBeforeSendHeaders`), khóa điều hướng nội bộ và nhúng sẵn runtime `php`, `php.ini`, `git`, `gh`, `zenity`.

```bash
# Cài phụ thuộc (trên NixOS dùng ELECTRON_SKIP_BINARY_DOWNLOAD=1 để tận dụng Electron bản địa của Nix)
ELECTRON_SKIP_BINARY_DOWNLOAD=1 npm --prefix desktop-electron install

# Chạy kiểm thử đơn vị
npm --prefix desktop-electron test

# Chạy thử chế độ dev
npm --prefix desktop-electron start

# Đóng gói bản Linux kèm PHP/Git/gh/Zenity nhúng
npm --prefix desktop-electron run pack:linux

# Mở bản đã đóng gói
./dist/electron/linux-unpacked/git-gui
```
