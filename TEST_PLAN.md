# Kế hoạch kiểm thử Git GUI trên Windows (XAMPP)

Cập nhật: 2026-12-29. Đây là danh mục **cần kiểm thử**, không phải báo cáo đã chạy. Phạm vi: chỉ kiểm thử trên **Windows chạy bằng XAMPP** (`C:\xampp\php\php.exe -S localhost:8000 -t frontend/public backend/router.php`, và tùy chọn kiểm tra qua Apache VirtualHost của XAMPP), mở trên trình duyệt Windows (Chrome / Edge / Firefox). Không thuộc phạm vi bản này: Linux/macOS, ứng dụng desktop Tauri/WebViewGTK, gói Nix/tar Linux và Docker. Không thể chứng minh mọi lỗi đều được bao phủ chỉ từ danh mục này.

Tổng danh mục: **196 ca / 19 nhóm** (84 P0, 112 P1) và **65 route API**. Biến thể theo trình duyệt/dữ liệu có thể làm số lượt chạy lớn hơn số ca.

## 1. Cách sử dụng và điều kiện nghiệm thu

- Mỗi dòng là một ca; các biến thể trong dòng phải chạy riêng và ghi bằng chứng riêng. ID giữ ổn định khi bổ sung; thêm số mới thay vì đổi số ca hiện có.
- P0: mất dữ liệu, sai quyền, sai nội dung Git/remote hoặc hỏng luồng chính; phải chạy trước phát hành. P1: chức năng còn lại, lỗi/biên, khả dụng và tương thích trên Windows/XAMPP.
- Tất cả ca trong bản này mặc định **Not run**. Có suite liên quan không có nghĩa ca đó đã tự động hóa đầy đủ, đã chạy hoặc đã Pass. Đối chiếu từng assertion trước khi đánh dấu mức bao phủ.
- Trạng thái hợp lệ: Not run / Pass / Fail / Blocked / N/A. Blocked cần lý do và điều kiện gỡ chặn; N/A cần nêu điều kiện không áp dụng và người chấp nhận.
- Đầu vào nghiệm thu: có commit ID, fixture cô lập, máy Windows cài XAMPP + Git for Windows + Composer sẵn sàng, suite tự động chạy được. Đầu ra: tất cả P0 áp dụng Pass; P1 đã chạy hoặc có ngoại lệ được chấp nhận; không còn lỗi mất dữ liệu/quyền/hỏng luồng chính chưa xử lý; lưu log và bằng chứng.
- Không thay test thật bằng việc đánh dấu checklist. Không dùng số lượng test/assertion cũ trong PROGRESS.md làm chuẩn cố định; lấy tổng từ lần chạy thực tế.

## 2. Dữ liệu và môi trường chuẩn bị

| Mã | Dữ liệu / điều kiện |
|---|---|
| F1 | Repo tạm và bare remote tạm trên Windows: repo rỗng; trên 30 commit; merge; nhánh khác lịch sử; rename/delete; staged/unstaged/untracked/ignored; detached HEAD; upstream ahead/behind. |
| F2 | Tệp rỗng/text/binary, LF/CRLF, UTF-8 hỏng, tên tiếng Việt/khoảng trắng/dấu trừ, dòng dài; thư mục denied/ngoài `allowed_roots` (vd. ổ đĩa khác `D:\...`) và symlink/junction thử nghiệm trên Windows. |
| F3 | Repo GitHub thử public/private, owner admin, collaborator write/read, người ngoài, token hạn chế/thu hồi; org nếu có. Nhánh protected, repo archived, issue locked, repo thiếu Issues/type, pending invitation/fork. |
| F4 | Mock GitHub success/rỗng/401/403/404/409/422/429/5xx, timeout, JSON lỗi, dữ liệu HTML nguy hiểm; chỉ dùng chuỗi fixture vô hại để kiểm tra escape. |
| F5 | Dự án mẫu và fixture PHP/JS/HTML/CSS/SQL: import/include/global-call, API/route, bảng/view/FK/query, tham chiếu không giải được, folder rỗng, vòng phụ thuộc, trên 1.000 node/cạnh dài. |
| F6 | Windows 10/11; XAMPP (PHP 8.2/8.3 tại `C:\xampp\php\php.exe`, Apache nếu kiểm tra chế độ VirtualHost); Git for Windows; Composer; Node.js (nếu chạy suite frontend); trình duyệt Chrome/Edge/Firefox trên Windows. |

Chỉ thao tác xóa/restore/push/fork/issue/label/collaborator trên fixture/repo thử được cho phép. Cô lập `USERPROFILE`/`HOME` hoặc `GIT_CONFIG_GLOBAL` khi thử nghiệm để không sửa identity, token hoặc repo thật. Chụp HEAD, index, worktree, remote refs và nội dung quan trọng trước/sau các ca P0; dùng Git CLI/GitHub làm đối chứng. Dọn tài nguyên test theo danh sách đã tạo, không xóa rộng.

## 3. Danh mục ca kiểm thử

Cột “Bước / biến thể” là thao tác cần thực hiện sau khi chuẩn bị fixture của nhóm. Kỳ vọng là yêu cầu nghiệm thu cần xác nhận; nếu hành vi hiện tại khác, ghi Fail hoặc câu hỏi đặc tả, không tự sửa kỳ vọng để test qua.

### ENV — Khởi chạy và môi trường (Windows / XAMPP)

Chuẩn bị: F1, F2, F6.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitLocatorTest.php; backend/tests/GitRunnerTest.php; backend/tests/NativeFolderPickerTest.php.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| ENV-01 | P0 | Khởi chạy bằng `C:\xampp\php\php.exe -S localhost:8000 -t frontend/public backend/router.php`; mở `http://localhost:8000` và `http://127.0.0.1:8000` | Trang tải đủ tài nguyên; `/api/check` trả thông tin Git for Windows đúng; không lỗi JS. |
| ENV-02 | P1 | Chiếm cổng 8000 rồi khởi chạy lại bằng `C:\xampp\php\php.exe -S localhost:8765 -t frontend/public backend/router.php` | Cổng bận báo rõ; đổi cổng hoạt động, URL API theo origin mới. |
| ENV-03 | P1 | Chạy bản source chưa cài `vendor` trong bản sao thử nghiệm; sau đó chạy `composer install` với PHP của XAMPP | Có lỗi phụ thuộc có thể chẩn đoán; sau `composer install` chạy được. |
| ENV-04 | P0 | Tạm bỏ Git khỏi `PATH`; thử cấu hình `git_path` trong `backend/config/app.php` (vd. `C:\Program Files\Git\cmd\git.exe`) và trường hợp không có Git | Ưu tiên đúng `git_path`/PATH; không có Git thì báo lỗi rõ. |
| ENV-05 | P1 | Cho Git không đủ quyền chạy, timeout hoặc trả lỗi | Không treo vô hạn; báo lệnh thất bại và lý do an toàn. |
| ENV-06 | P1 | Bấm **Chọn thư mục…** để mở Windows Explorer (qua PowerShell); chọn thư mục và thử bấm Hủy | Mở đúng thư mục Windows (`C:\...`); bấm Hủy không đổi repo, không báo lỗi giả. |
| ENV-07 | P1 | Chọn thư mục ở ổ đĩa ngoài `allowed_roots` mặc định khi chưa đặt và sau khi đặt `$env:GIT_GUI_ALLOWED_ROOTS` (phân cách bằng `;`); thử fallback hộp thoại web khi picker native báo unsupported | Chặn khi chưa cấp quyền; mở được sau khi cấu hình biến môi trường; fallback web không kẹt loading. |
| ENV-08 | P1 | Chọn đường dẫn không tồn tại, không đọc được, Unicode tiếng Việt, khoảng trắng (vd. `C:\...\Thư mục test`) | Đường dẫn hợp lệ mở đúng; lỗi rõ, giữ repo đang dùng khi chọn thất bại. |
| ENV-09 | P1 | Duyệt thư mục rất nhiều mục, thư mục trống và thư mục đã là repo | Hiển thị rỗng/truncated đúng khi có; nhãn `(repo)` và đường dẫn cha chính xác. |
| ENV-10 | P1 | (Tùy chọn) Chạy qua Apache của XAMPP với VirtualHost `DocumentRoot` tới `frontend\public` + rewrite `/api/...` về `backend\router.php`; kiểm tra `post_max_size` trong `C:\xampp\php\php.ini` cho API phân tích (32 MiB) | Nếu dùng Apache: giao diện và `/api/check` chạy đúng, không lỗi giới hạn POST khi đã cấu hình `php.ini`; ghi N/A nếu chỉ chạy bằng `C:\xampp\php\php.exe -S`. |

### GIT — Git local: repo, trạng thái, stage và commit

Chuẩn bị: F1, F2.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitCommandsTest.php; frontend/tests/changes-commit.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| GIT-01 | P0 | Init thư mục mới với addAll bật rồi tắt | Tạo `.git`; chỉ stage khi yêu cầu; tôn trọng `.gitignore`. |
| GIT-02 | P0 | Init repo có sẵn hoặc thư mục con của repo | Từ chối, không ghi đè `.git` hay thay đổi lịch sử. |
| GIT-03 | P1 | Init với tên nhánh hợp lệ và tên nhánh không hợp lệ | Đúng nhánh đã chọn; tên sai bị từ chối trước khi ghi. |
| GIT-04 | P0 | Tạo/sửa/xóa/rename file; có staged, unstaged và untracked đồng thời | Status phân nhóm, số lượng và đường dẫn đúng Git thực tế. |
| GIT-05 | P1 | Xem status repo chưa có commit, detached HEAD, ahead/behind upstream | Nhánh/trạng thái hiển thị đúng; không crash khi thiếu upstream/HEAD. |
| GIT-06 | P0 | Stage từng tệp và add tất cả; có file ignored | Chỉ tệp yêu cầu được stage; ignored không bị thêm ngoài ý muốn. |
| GIT-07 | P1 | Stage danh sách rỗng, đường dẫn thiếu, đường dẫn có dấu hoặc bắt đầu bằng dấu trừ | Input sai bị từ chối; tên tệp literal được xử lý chính xác. |
| GIT-08 | P0 | Commit khi thiếu name/email, không có staged hoặc message rỗng | UI khóa đúng; gọi trực tiếp API cũng từ chối, không tạo commit. |
| GIT-09 | P0 | Commit có message Unicode/nhiều dòng; cùng lúc còn thay đổi chưa stage | Commit chỉ chứa index; phần chưa stage giữ nguyên; hash trả về đúng. |
| GIT-10 | P0 | Nhấn commit liên tục, Enter lặp hoặc response chậm | UI chặn gửi lặp; không tạo commit ngoài ý muốn; nút được nhả sau lỗi. |
| GIT-11 | P1 | Hook pre-commit từ chối hoặc Git lock đang bận | Thông báo lý do; giữ index/worktree để sửa và thử lại. |
| GIT-12 | P1 | Đọc/lưu identity; bỏ trống name/email hoặc email không hợp lệ | Đọc đúng cấu hình; input sai không làm mất giá trị cũ. |
| GIT-13 | P1 | Lưu identity trong môi trường cô lập rồi khởi động lại máy chủ PHP XAMPP | Cấu hình lưu đúng phạm vi global của môi trường test, không sửa danh tính người dùng thật. |

### HIS — Lịch sử, diff, blame và trình xem mã local

Chuẩn bị: F1, F2.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitCommandsTest.php; frontend/tests/local-large-diff.cjs; frontend/tests/remote-commit-diff.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| HIS-01 | P1 | Xem log repo trống và repo có hơn 20 commit; tải thêm | Rỗng hợp lệ; phân trang đúng thứ tự, không trùng hoặc thiếu. |
| HIS-02 | P1 | Lọc log theo đường dẫn, chọn commit cũ hoặc revision không hợp lệ | Đúng tập commit; lỗi revision không làm mất giao diện. |
| HIS-03 | P0 | So sánh unstaged, staged, commit A/B và đổi A/B | Đúng phía trước/sau, số dòng, nội dung thêm/xóa và phạm vi file. |
| HIS-04 | P1 | Chọn hai commit bằng dropdown và nhập SHA ngoài danh sách | Đọc đúng revision; lựa chọn mới tự tải, không bị response cũ ghi đè. |
| HIS-05 | P1 | Xem diff file mới, xóa, rename, rỗng, binary và không có thay đổi | Thông báo và cấu trúc từng file đúng; binary không bị giải mã như text. |
| HIS-06 | P1 | Bật/tắt Chỉ tệp đang chọn; thu gọn từng file diff | Chỉ lọc đúng tệp ở chế độ phù hợp; mở một commit không hiện điều khiển thừa. |
| HIS-07 | P1 | Đọc code Unicode, CRLF, tab, dòng dài và comment nhiều dòng | Số dòng, tô cú pháp và escape HTML đúng; ngôn ngữ chưa hỗ trợ dùng text. |
| HIS-08 | P1 | Hover/bấm dòng để xem blame; có dòng chưa commit | Tác giả/SHA/thời gian đúng; thay đổi chưa commit có trạng thái riêng. |
| HIS-09 | P1 | Gọi blame với khoảng dòng hợp lệ, đảo khoảng, thiếu tệp hoặc vượt phạm vi | Khoảng đúng trả dữ liệu đúng; input sai báo lỗi, không đọc ngoài repo. |
| HIS-10 | P1 | Đổi file nhanh trong lúc code/blame đang tải | Chỉ dữ liệu của tệp hiện tại được hiển thị; phản hồi cũ không ghi đè. |
| HIS-11 | P0 | Commit trong repo tạm với 93 tệp, có tệp dài; mở so sánh A/B, mở/đóng tệp và bấm Xem tiếp đến cuối | Diff lớn ban đầu chỉ có tiêu đề, mỗi lượt tải tối đa 200 hàng; giữ đủ nội dung/số dòng/ghi chú, UI không đơ; đổi so sánh dọn vùng cũ. |
| HIS-12 | P1 | So sánh mã nhỏ, mã trên 60.000 ký tự và dòng dài trên 2.000 ký tự chứa HTML | Mã nhỏ giữ tô cú pháp nhiều dòng; mã lớn/minified dùng text đã escape; diff theo trang cuộn ngang, không chạy source như HTML. |

### RST — Khôi phục tệp và bảo toàn dữ liệu

Chuẩn bị: F1; so sánh snapshot trước/sau.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitCommandsTest.php.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| RST-01 | P0 | Chọn commit đích, khôi phục một tệp sạch | Nội dung đúng commit đích; các tệp không chọn giữ nguyên. |
| RST-02 | P0 | Chọn nhiều tệp và cả thư mục | Xác nhận liệt kê đúng tệp tracked; chọn thư mục chọn đủ con. |
| RST-03 | P1 | Bỏ chọn một tệp con sau khi chọn thư mục | Bỏ tích cha theo UI hai trạng thái; các tệp khác vẫn được chọn. |
| RST-04 | P0 | Hủy hộp xác nhận | Không sửa tệp/index/HEAD. |
| RST-05 | P0 | Một tệp trong nhóm có thay đổi chưa commit | Từ chối cả nhóm trước khi ghi; không khôi phục dở dang. |
| RST-06 | P0 | Một tệp không có ở commit đích hoặc commit sai | Từ chối cả nhóm; trạng thái trước/sau không đổi. |
| RST-07 | P0 | Có file ignored/untracked trùng đường dẫn đích | Không ghi đè dữ liệu local cần bảo vệ; lỗi nêu đường dẫn liên quan. |
| RST-08 | P0 | Gửi trực tiếp API với danh sách rỗng, traversal, đường dẫn tuyệt đối ngoài repo (`C:\...`) | Validation từ chối trước thao tác Git; không thoát phạm vi repo. |

### AUTH — Đăng nhập và phiên GitHub

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitHubAuthTest.php; frontend/tests/github-sidebar.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| AUTH-01 | P0 | Chưa đăng nhập: mở sidebar/status và gọi chức năng cần đăng nhập | UI đúng trạng thái; API từ chối truy cập cần quyền. |
| AUTH-02 | P0 | Đăng nhập bằng token hợp lệ, token sai, token bị thu hồi | Phiên hợp lệ đọc được tài khoản; token sai báo lỗi và không lưu phiên giả. |
| AUTH-03 | P0 | Device flow: start, mở `https://github.com/login/device` trên trình duyệt Windows, nhập mã, poll hoàn tất | Đúng `github.com/login/device`; polling theo interval; cập nhật UI một lần. |
| AUTH-04 | P1 | Device flow pending, slow_down, hết hạn hoặc người dùng từ chối | Điều chỉnh nhịp/hiển thị lý do; không polling vô hạn. |
| AUTH-05 | P1 | Hủy rồi bắt đầu device flow mới; đóng/mở sidebar khi đang chờ | Poll cũ được bỏ; không đăng nhập nhầm phiên. |
| AUTH-06 | P1 | Trình duyệt chặn mở tab mới hoặc không tự mở được trang device login | Hiển thị rõ URL `https://github.com/login/device` và mã để mở/nhập thủ công; không báo đã mở giả. |
| AUTH-07 | P1 | Tài khoản ẩn email; bật/tắt đồng bộ danh tính khi đăng nhập | Không ghi email rỗng; giữ cấu hình khi không yêu cầu đồng bộ. |
| AUTH-08 | P0 | Đăng xuất, khởi động lại máy chủ PHP XAMPP và gọi API bằng phiên cũ | Token/phiên local được dọn đúng; không tiếp tục dùng credential cũ. |
| AUTH-09 | P0 | Dùng token thiếu `repo`/`workflow`/`read:org` hoặc quyền tổ chức | Thông báo đúng giới hạn; không báo thành công cho thao tác bị GitHub từ chối. |
| AUTH-10 | P1 | Đổi tài khoản A sang B; request của A còn đang chờ | Không lộ hoặc ghi đè dữ liệu A vào phiên B. |

### REP — Danh sách, tìm kiếm và đọc repository GitHub

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitHubRepositoriesTest.php; backend/tests/GitHubDiscovery; backend/tests/GitHubRepository/RepositoryAccessTest.php; frontend/tests/discovery.cjs; frontend/tests/repository-documents.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| REP-01 | P0 | Tải repo của owner, collaborator và repo được cấp quyền | Đúng danh sách theo token; private không xuất hiện với tài khoản không có quyền. |
| REP-02 | P1 | Lọc Public/Private, gõ tên, tải lại, danh sách rỗng | Bộ lọc và trạng thái loading/rỗng/lỗi nhất quán. |
| REP-03 | P1 | Tìm bằng tên, `owner/repo`, `@username`, link GitHub và đuôi `.git` | Parse đúng repo hoặc hồ sơ; URL không thành từ khóa lọc local sai. |
| REP-04 | P1 | Chọn gợi ý bằng chuột, phím lên/xuống, Enter, Escape | Đúng mục được chọn; đóng gợi ý và focus hợp lý. |
| REP-05 | P1 | Tên trùng repo/tài khoản; nhập nhanh nhiều từ khóa | Phân loại rõ; response cũ không ghi đè truy vấn mới. |
| REP-06 | P1 | Mở hồ sơ công khai, load more, lọc repo đã tải, quay Repo của tôi | Giữ đúng bối cảnh và phân trang; không lộ repo private người khác. |
| REP-07 | P1 | Tìm không có kết quả, input sai host, profile không tồn tại | Báo lỗi/rỗng rõ; không truy cập URL ngoài GitHub tùy ý. |
| REP-08 | P1 | Mở repo và duyệt thư mục/file theo nhánh hoặc SHA | Tệp, breadcrumb và thống kê đúng ref; không lẫn dữ liệu giữa repo. |
| REP-09 | P1 | Chuyển README/Giấy phép; đổi nhánh có hoặc thiếu tệp tương ứng | Nội dung theo nhánh; tab thiếu bị khóa đúng, không giữ nội dung cũ. |
| REP-10 | P1 | Đọc file lớn, binary, rỗng và path Unicode | Hiển thị giới hạn đúng; không dựng code sai hoặc crash. |
| REP-11 | P0 | Markdown/filename/message chứa HTML, script hoặc URL nguy hiểm | Hiển thị an toàn, không thực thi script trong ứng dụng. |
| REP-12 | P1 | Nhấn tải ZIP với tên repo Unicode, lỗi upstream và mất mạng | Archive đúng ref; header/tên file hợp lệ trên Windows; lỗi không tạo tải giả. |
| REP-13 | P1 | Clone repo vào thư mục mới; đích có sẵn dữ liệu, thiếu quyền, auth lỗi | Clone đúng đích (`Downloads\<repo>-<nhánh>`); không ghi đè thư mục có dữ liệu; báo lỗi đủ lý do. |

### NEW — Tạo repository GitHub

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/CreateGitHubRepositoryTest.php; backend/tests/GetGitHubRepositoryOptionsTest.php; frontend/tests/create-repository.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| NEW-01 | P0 | Tạo repo Public và Private với tên hợp lệ | Repo thật có visibility đúng; mở đúng trang sau thành công. |
| NEW-02 | P1 | Chọn README, mẫu gitignore, license và thuật toán hash được UI hỗ trợ | Options gửi đúng; GitHub không hỗ trợ thì báo lỗi, không báo thành công giả. |
| NEW-03 | P1 | Tên rỗng, sai định dạng, quá dài, trùng tên | Form/API từ chối thích hợp; giữ dữ liệu form để sửa. |
| NEW-04 | P0 | Token không có quyền tạo repo hoặc tài khoản bị giới hạn | Từ chối rõ; không tạo repo một phần rồi báo thành công. |
| NEW-05 | P1 | Lỗi tải options, mất mạng khi gửi hoặc click liên tục | Có retry; chống gửi lặp; sau timeout kiểm tra repo có tồn tại trước khi gửi lại. |

### BR — Quản lý nhánh GitHub

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitHubBranches; frontend/tests/manage-branches.cjs; frontend/tests/branch-search.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| BR-01 | P1 | Tải nhiều nhánh, tìm kiếm có/không dấu và Enter/Escape | Chọn đúng tên nhánh gốc; giữ giá trị thực, không đổi ref theo nhãn hiển thị. |
| BR-02 | P0 | Tạo nhánh từ nhánh gốc cụ thể | Nhánh mới trỏ đúng SHA nguồn; local không tự thay đổi. |
| BR-03 | P1 | Tạo tên rỗng, tên Git sai hoặc trùng | Chặn input hoặc hiện lỗi upstream; không tạo nhánh ngoài yêu cầu. |
| BR-04 | P0 | Gộp nguồn vào đích và xác nhận | Đúng hướng nguồn → đích; báo thành công với kết quả thực tế. |
| BR-05 | P0 | Gộp xung đột, không có lịch sử chung, cùng nhánh hoặc đã đồng bộ | Thông báo đúng tình huống; không force hoặc đổi đích ngầm. |
| BR-06 | P0 | Đổi tên nhánh thường và nhánh mặc định/được bảo vệ | Áp dụng quyền GitHub; chỉ admin được thao tác đặc biệt khi được cho phép. |
| BR-07 | P0 | Xóa nhánh thường, mặc định, protected; hủy xác nhận | Chỉ nhánh hợp lệ bị xóa sau xác nhận; nhánh cấm và local giữ nguyên. |
| BR-08 | P0 | Đặt default branch với admin và với quyền write/read | Chỉ admin được phép; badge/default và dropdown cập nhật sau thành công. |
| BR-09 | P1 | Nhánh bị xóa hoặc đổi trên GitHub trong lúc form đang mở | Báo lỗi và cho tải lại; không thao tác nhầm nhánh. |

### FORK — Fork repository

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitHubForks; frontend/tests/forks.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| FORK-01 | P1 | Repo của mình và repo người khác | Owner có Push/Branch/Issue/Manage; repo khác có Issue/Fork theo thiết kế. |
| FORK-02 | P1 | Mở options owner cá nhân/tổ chức; thiếu `read:org` | Vẫn chọn cá nhân được; tổ chức hiển thị theo quyền thật. |
| FORK-03 | P0 | Fork với tên/mô tả hợp lệ; chỉ nhánh mặc định bật rồi tắt | Tạo đúng owner, nguồn và phạm vi nhánh; chờ sẵn sàng rồi mở repo mới. |
| FORK-04 | P0 | Tên đích đã là fork đúng nguồn hoặc trùng repo khác nguồn | Mở fork đúng nguồn, giữ mô tả hiện tại; repo khác nguồn báo xung đột. |
| FORK-05 | P1 | GitHub đang xử lý lâu hoặc status lỗi; bấm Kiểm tra lại fork | Giữ đích đã tạo; retry status không tạo fork lặp. |
| FORK-06 | P1 | Fork tạo xong nhưng cập nhật mô tả lỗi | Báo phần thất bại và giữ đường dẫn mở fork, không yêu cầu tạo lại. |
| FORK-07 | P0 | Repo private/archived hoặc policy tổ chức cấm fork | Phản ánh từ chối GitHub; không ghi vào repo nguồn. |
| FORK-08 | P1 | Owner/tên sai, thiếu quyền hoặc gửi form nhiều lần | Validation và chống gửi lặp; giữ input sau lỗi. |

### ISS — Issue, timeline và bình luận

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitHubIssues; frontend/tests/issues.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| ISS-01 | P1 | Danh sách issue: tìm kiếm, Open/Closed, tác giả, label, assignee, type, sort | Kết quả và tham số truy vấn đúng bộ lọc; không lẫn pull request khi không yêu cầu. |
| ISS-02 | P1 | Phân trang, rỗng, hơn giới hạn tìm kiếm GitHub | Hiển thị load more/giới hạn; không bỏ qua cảnh báo 1.000 kết quả. |
| ISS-03 | P0 | Tạo issue với title/body hợp lệ, Unicode, Markdown | Tạo đúng repo, nội dung; số issue và trang chi tiết nhất quán. |
| ISS-04 | P1 | Title rỗng/quá dài, option sai, metadata không được hỗ trợ | Từ chối rõ; Type chỉ xuất hiện khi repo hỗ trợ. |
| ISS-05 | P1 | Chọn Draft/Backlog/Todo/In progress/In review khi tạo | Trạng thái gửi theo khả năng repo và quyền; mặc định đúng Backlog. |
| ISS-06 | P1 | Create more và mở lại form sau lỗi | Tạo liên tiếp theo lựa chọn; không mất draft khi gửi lỗi. |
| ISS-07 | P1 | Write/Preview, thanh Markdown, Ctrl+Enter và nội dung nguy hiểm | Preview an toàn; shortcut hoạt động; không gửi lặp hoặc thực thi HTML nguy hiểm. |
| ISS-08 | P1 | Mở issue, load more timeline; lỗi tải và retry | Đúng thứ tự hoạt động/bình luận; không lặp mục hoặc mất nội dung đã tải. |
| ISS-09 | P0 | Bình luận thành công, rỗng, không có quyền, locked/archived | Kiểm tra backend; lỗi giữ draft, gửi lại có kiểm soát. |
| ISS-10 | P0 | Sửa issue và đóng/mở lại bằng owner, tác giả, collaborator, người ngoài | Chỉ thao tác được GitHub cho phép; không suy quyền chỉ từ UI. |
| ISS-11 | P1 | Chọn Done/Not planned; chọn Duplicate với issue nguồn cùng repo | Đúng lý do đóng; Duplicate yêu cầu số hợp lệ, không tham chiếu repo khác. |
| ISS-12 | P0 | Xem sidebar bằng owner và collaborator/admin không trùng owner | Chỉ tài khoản trùng owner được thấy sidebar theo quy tắc sản phẩm hiện tại. |
| ISS-13 | P0 | Bấm tên mục hoặc bánh răng Assignees/Labels/Type; tìm và lưu | Cả hai cách mở đúng form, focus ô tìm; tải/lưu và báo lỗi rõ. |
| ISS-14 | P1 | Mất quyền trong lúc sửa, repo archived/locked, trạng thái đổi từ xa | Kiểm tra lại ở backend; giữ draft và cho tải lại dữ liệu. |
| ISS-15 | P1 | Đổi issue hoặc đóng trang khi request cũ đang chạy | Không chèn timeline/metadata cũ vào issue mới. |
| ISS-16 | P1 | Kiểm tra liên kết và các mục sidebar được loại bỏ | Không xuất hiện nút chỉ mở GitHub đã bỏ; giữ liên kết do người dùng viết và device login. |

### LBL — Quản lý label

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitHubLabels; frontend/tests/issues.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| LBL-01 | P1 | Tải, tìm label, lọc Active/Archived | Đúng danh sách và trạng thái; rỗng/lỗi có chỉ dẫn. |
| LBL-02 | P0 | Tạo/sửa tên, mô tả và màu | Lưu đúng giá trị; issue dùng label phản ánh tên/màu mới theo GitHub. |
| LBL-03 | P1 | Tên trống/trùng, màu sai, dữ liệu quá dài | Validation/UI báo rõ; không mất dữ liệu form. |
| LBL-04 | P0 | Archive/unarchive label khi đủ quyền | Trạng thái cập nhật; không nhầm với xóa label. |
| LBL-05 | P0 | Xóa label đang gắn issue/PR; hủy hoặc xác nhận | Có cảnh báo tác động; hủy không đổi; xác nhận chỉ xóa label đã chọn. |
| LBL-06 | P0 | Gọi create/update/delete bằng token thiếu quyền hoặc repo archived | Backend từ chối; UI không báo thành công giả. |

### COL — Cộng tác viên và lời mời

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitHubCollaborators; frontend/tests/collaborators.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| COL-01 | P0 | Owner có admin mở danh sách thành viên và lời mời | Hiển thị đúng quyền, phân biệt trực tiếp và pending. |
| COL-02 | P0 | Mời username hợp lệ với quyền Write | Gửi một lời mời; nêu người nhận phải chấp nhận. |
| COL-03 | P1 | Username rỗng/sai, đã là thành viên, đã có lời mời | Phản hồi phù hợp, không tạo lời mời trùng. |
| COL-04 | P0 | Gỡ quyền trực tiếp hoặc hủy lời mời; hủy hộp xác nhận | Hủy giữ nguyên; xác nhận đúng đối tượng, cập nhật danh sách. |
| COL-05 | P0 | Cố gỡ owner/chính tài khoản đăng nhập hoặc gọi API thiếu admin | Từ chối ở backend; quyền không bị thay đổi. |
| COL-06 | P1 | Người nhận chấp nhận lời mời; quyền vẫn có qua team/tổ chức | Danh sách phản ánh thay đổi; không tuyên bố xóa toàn bộ quyền khi chỉ gỡ trực tiếp. |
| COL-07 | P0 | Repo archived hoặc policy tổ chức chặn mời/gỡ | Chỉ xem khi phù hợp; báo lỗi policy và giữ trạng thái nhất quán. |

### REMOTE — Lịch sử và diff commit GitHub

Chuẩn bị: F3, F4.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/GitHubHistory; frontend/tests/github-history.cjs; frontend/tests/remote-commit-diff.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| REMOTE-01 | P1 | Mở History theo nhánh và thư mục đang xem | Duy trì đúng ref/path; commit nhóm theo ngày. |
| REMOTE-02 | P1 | Lọc tác giả, All time và khoảng ngày hợp lệ/sai | Đúng tập commit; khoảng sai báo rõ và không gửi query sai. |
| REMOTE-03 | P1 | Load more khi nhánh có commit mới hoặc lịch sử có merge | Các trang ghim đầu nhánh; không mất commit merge hoặc lặp dữ liệu. |
| REMOTE-04 | P1 | Kiểm tra avatar, author, SHA, copy SHA và Verified | Giá trị theo dữ liệu GitHub, escape an toàn; copy đầy đủ SHA. |
| REMOTE-05 | P1 | Checks loading, thành công/thất bại, thiếu quyền, retry | Giới hạn tối đa ba request đồng thời; dữ liệu thiếu có cảnh báo. |
| REMOTE-06 | P0 | Mở commit có một/nhiều parent, tệp mới/xóa/rename/binary | SHA, parent, thống kê và patch đúng; không giả diff cho binary/patch thiếu. |
| REMOTE-07 | P1 | Trên 20 tệp, diff lớn, phân trang tệp tới giới hạn 3.000 | Thu gọn/load more đúng; nêu giới hạn, không coi dữ liệu thiếu là đầy đủ. |
| REMOTE-08 | P1 | Tìm trong patch, Match case, trước/sau, wrap, unified/split | Tìm đúng phần patch đã tải; mở phần thu gọn khi có kết quả. |
| REMOTE-09 | P0 | Browse files và xem tệp đã xóa | Browse đúng SHA; file xóa đọc từ parent phù hợp, không lấy HEAD hiện tại. |
| REMOTE-10 | P1 | Quay Repository, đổi branch/commit nhanh, request lỗi hoặc trang đóng | Giữ bối cảnh; bỏ response cũ; retry không nhân đôi dữ liệu. |

### PUSH — Preview, gửi tệp và đồng bộ remote

Chuẩn bị: F1, F3, F4; snapshot HEAD/index/worktree/remote. Lưu ý: PHP tích hợp trên Windows (`php.exe -S`) xử lý tuần tự từng request (không có nhiều worker), nên không yêu cầu kiểm tra song song cấp desktop worker.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/PushSelectedFilesTest.php; backend/tests/PushCommitsTest.php; backend/tests/ReadPushPreviewTest.php; backend/tests/ReadSelectedFilesPreviewTest.php; backend/tests/ResolveGitHubPushTargetTest.php; backend/tests/SyncRemoteRepositoryTest.php; frontend/tests/push-commits.cjs; frontend/tests/push-file-tree.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| PUSH-01 | P0 | Mở Push, chọn repo/owner và nhánh đích; tải preview | Đúng nguồn/đích, SHA snapshot và thông điệp gần nhất; không ghi dữ liệu thật khi preview. |
| PUSH-02 | P0 | Chọn một/nhiều/toàn bộ tệp, tích thư mục và bỏ một con | Đúng tập tệp; nút gửi chỉ bật khi có khác biệt được chọn. |
| PUSH-03 | P0 | Gửi một phần trong repo có nhiều commit và thay đổi chưa commit | Remote nhận đúng tệp đã chọn từ commit; HEAD/index/worktree local giữ nguyên. |
| PUSH-04 | P0 | Gửi binary và tệp có Unicode, khoảng trắng, dấu trừ hoặc path literal | Nội dung byte chính xác từ commit, không lấy bản chưa commit. |
| PUSH-05 | P0 | Gửi tệp xóa; chọn thay file thành thư mục | Chỉ xóa đường dẫn đã chọn; không xóa parent/tệp remote chưa chọn ngoài ý muốn. |
| PUSH-06 | P0 | Nhánh đích có nội dung khác hoặc không có lịch sử chung | Tạo commit riêng giữ lịch sử đích; không force push hoặc thay toàn bộ nhánh. |
| PUSH-07 | P0 | Đích mới chưa có nhánh hoặc repo nguồn chưa cấu hình remote | Tạo đúng đích theo lựa chọn; nhánh mới chỉ chứa tệp đã chọn và quan hệ parent phù hợp. |
| PUSH-08 | P0 | Gửi lặp sau partial push và gửi cùng nguồn sang nhánh khác | Preview chỉ còn khác biệt đúng từng đích; không nhầm cache giữa các nhánh. |
| PUSH-09 | P0 | Đích có thay đổi sau preview hoặc SHA snapshot cũ | Từ chối trước publish, yêu cầu tải lại/xác nhận; không ghi đè commit mới. |
| PUSH-10 | P0 | Hai preview/preview và Push xen kẽ cùng repo, khác remote | Ref tạm riêng, không ghi đè snapshot; dọn ref khi thành công/lỗi. |
| PUSH-11 | P0 | Selection rỗng, tệp không thuộc preview, traversal, remote/ref sai | API từ chối trước ghi; remote và local không đổi. |
| PUSH-12 | P0 | Branch protection, hook hoặc token thiếu `workflow` từ chối push | Hiển thị cả lý do stderr/stdout cần thiết, không lộ credential; local giữ nguyên. |
| PUSH-13 | P1 | Push chậm, mất mạng, timeout hoặc nhấn gửi liên tục | Có tiến trình; chống gửi lặp; kiểm tra remote sau kết quả không rõ trước retry. |
| PUSH-14 | P1 | Kiểm tra fetch/pull/push của dịch vụ đồng bộ bằng bare remote thử | Đúng action/remote/branch; lỗi và conflict không bị bỏ qua; không khẳng định có UI nếu chưa có. |

### SCAN — Phân tích mã nguồn: dữ liệu và liên kết

Chuẩn bị: F5.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/CodebaseAnalysisTest.php; frontend/tests/analysis-stats.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| SCAN-01 | P0 | Mở Analysis khi chưa chọn repo, đã có repo và chuyển repo | Chưa repo hiện nhắc mở; có repo quét đúng, không tự thay bằng demo; đổi repo cập nhật graph. |
| SCAN-02 | P1 | Tải Mẫu, quét thư mục trống, một tệp và nhiều tầng thư mục | Graph hợp lệ, root/thư mục rỗng/thống kê đúng; không yêu cầu repo phải có commit để phân tích mã. |
| SCAN-03 | P1 | Quét có build output, ignored paths, binary và UTF-8 hỏng | Bỏ đúng mục theo scanner; binary được đánh dấu, JSON không rỗng vì encoding. |
| SCAN-04 | P0 | Quét symlink/junction ra ngoài `allowed_roots`, traversal và thư mục không đọc được | Không đọc dữ liệu ngoài quyền; báo lỗi/giới hạn rõ. |
| SCAN-05 | P1 | PHP include/require/use, JS import và lời gọi JS toàn cục | Cạnh trỏ đúng tệp hỗ trợ; không tạo tệp trùng chỉ khác chuẩn đường dẫn (`\`/`/`). |
| SCAN-06 | P1 | HTML/CSS liên kết tài nguyên, fetch/API/form/route | Đúng loại cạnh, endpoint và vị trí dòng theo mẫu được hỗ trợ. |
| SCAN-07 | P1 | SQL schema bảng/view/khóa ngoại và truy vấn tham chiếu bảng | Tạo đúng DB node/cạnh; không cần kết nối hoặc sửa database thật. |
| SCAN-08 | P1 | Tham chiếu không giải được, mã động, file lạ, vòng phụ thuộc | Không crash; giữ dữ liệu phù hợp, không tuyên bố suy ra đầy đủ lời gọi động. |
| SCAN-09 | P1 | Analyze files có `extraFolders` và `projectName`; gửi lại cùng dữ liệu | Cấu trúc/id/thống kê nhất quán; không nhân đôi node/cạnh. |
| SCAN-10 | P1 | Metadata graph thiếu `stats` hoặc không đủ field tùy chọn | UI bổ sung/hiển thị an toàn theo contract, không lỗi `graph.stats`. |
| SCAN-11 | P0 | POST analyze/export thiếu files, sai kiểu, path lỗi và JSON quá dung lượng | Trả lỗi hợp lệ; không ghi tệp local hoặc trả phản hồi HTML stack trace. |
| SCAN-12 | P1 | Kéo-thả thư mục nhiều tầng trên trình duyệt Windows; hủy hoặc API trình duyệt không hỗ trợ | Đọc đủ theo khả năng; dọn overlay/loading, thông báo lỗi có thể xử lý. |

### GRAPH — Canvas, Explorer, Inspector và tương tác

Chuẩn bị: F5, F6; chuột thật trên trình duyệt Windows (Chrome/Edge/Firefox).

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): frontend/tests/analysis-open.cjs; frontend/tests/analysis-zoom.cjs; frontend/tests/analysis-large-graph.cjs; frontend/tests/analysis-label-grid.cjs; frontend/tests/analysis-inspector-scroll.cjs.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| GRAPH-01 | P0 | Thu nhỏ toàn bộ graph rồi chọn node file/API/DB, tâm và hull folder | Chọn đúng đối tượng; jitter nhẹ không bị nhầm thành drag, Inspector mở đúng. |
| GRAPH-02 | P1 | Wheel zoom tại con trỏ, kéo nền pan và Vừa màn hình | Camera đúng tâm/giới hạn; không cuộn document hoặc gây trôi bố cục. |
| GRAPH-03 | P1 | Double-click folder, kéo node/folder và kéo minimap | Focus đúng cụm; vị trí/khung nhìn đồng bộ, không thay dữ liệu mã nguồn. |
| GRAPH-04 | P1 | Thu gọn/mở rộng cây thư mục và chọn file | Tree, lựa chọn, node và Inspector nhất quán. |
| GRAPH-05 | P1 | Tìm theo tên/path, chip ngôn ngữ và các tùy chọn cạnh/viền/nhãn | Lọc đúng; không làm mất geometry/camera ngoài thay đổi cần thiết. |
| GRAPH-06 | P0 | Chọn node, đóng Inspector; lặp 20 lần sau commit rồi vào Analysis | Không treo; nút đóng nhận click; không giữ pointer capture sau pointerup. |
| GRAPH-07 | P0 | Pointer cancel, lost capture, kéo ra ngoài canvas, đổi graph khi callback đang chờ | Giải phóng trạng thái kéo; không mở Inspector cũ hoặc callback graph cũ. |
| GRAPH-08 | P0 | Cuộn cuối Inspector, hover liên kết dài rồi bấm số dòng/đường dẫn | Chỉ cuộn code-box/Inspector; document/iframe/parent không trôi; đúng tệp/dòng đích. |
| GRAPH-09 | P1 | Bấm liên kết có dòng không tồn tại và đổi node nhanh trước RAF | Không throw; không flash/cuộn nội dung đã detached; chỉ render lựa chọn mới nhất. |
| GRAPH-10 | P1 | Xem code dài, nhiều liên kết gọi đi/được gọi, HTML trong source | Escape đúng, số dòng/tag/link đúng; cuộn và đóng panel vẫn dùng được. |
| GRAPH-11 | P1 | Zoom/pan trên hơn 500/1.000 node; cạnh vượt viewport hoặc rất dài | Không mất cạnh cắt màn hình/node quay lại viewport; hạn chế paint, không bật blur gây nghẽn trên cạnh focus. |
| GRAPH-12 | P1 | 100 pointer events trong một frame; lọc/tìm nhiều lần | Coalescing/hull/hit-test theo frame; không tăng vô hạn callback hoặc tính hull thừa. |
| GRAPH-13 | P1 | Đổi Analysis ↔ Explorer/Changes/History và resize cửa sổ trình duyệt | Sidebar/tab khôi phục đúng; canvas vừa vùng hiển thị, không xung đột CSS. |
| GRAPH-14 | P1 | Light/dark, Windows scaling (125%/150%), cửa sổ hẹp và đa màn hình | Chữ/nút đọc được; tọa độ hit-test đúng theo scale; thanh cuộn không che nút đóng. |

### EXPORT — Workspace mô phỏng và xuất dữ liệu

Chuẩn bị: F5; so sánh tệp local trước/sau.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/CodebaseAnalysisTest.php.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| EXPORT-01 | P0 | Sửa code trong Inspector và Ctrl+S | Cập nhật workspace phân tích và liên kết; không tự ghi file repository trên đĩa. |
| EXPORT-02 | P1 | Tạo/đổi tên/xóa tệp hoặc thư mục mô phỏng; tên trùng/rỗng/sai | Cập nhật graph đúng; validation rõ; xóa có xác nhận theo UI; file local không đổi. |
| EXPORT-03 | P1 | Tạo thư mục rỗng, đổi tên thư mục cha có nhiều con | Giữ cấu trúc, đường dẫn con và liên kết nhất quán. |
| EXPORT-04 | P1 | Hủy edit/xóa, re-analyze lỗi hoặc chuyển nguồn đang sửa | Không làm mất dữ liệu ngoài thao tác đã xác nhận; báo rõ khi thay workspace; kiểm tra nguy cơ mất sửa mô phỏng. |
| EXPORT-05 | P1 | Xuất PNG ở graph nhỏ/lớn và sau zoom/lọc | Ảnh tải được, phản ánh trạng thái xuất; không tệp trắng hoặc lỗi canvas. |
| EXPORT-06 | P0 | Xuất một HTML, mở bằng `file:///C:/...` trên trình duyệt Windows khi ngắt mạng | Đủ tài nguyên offline; chọn node/Inspector hoạt động; không cần PHP hoặc CDN. |
| EXPORT-07 | P1 | Xuất bộ `index.html`/`styles.css`/`diagram.js`; hủy thư mục, quyền ghi lỗi | Đủ ba tệp và đường dẫn đúng; fallback downloads khi phù hợp; không báo lưu thành công giả. |
| EXPORT-08 | P0 | Xuất source/filename chứa script, dấu đóng thẻ và Unicode | HTML không phá cấu trúc hoặc chạy source được nhúng như script. |
| EXPORT-09 | P1 | Export khi chưa có graph, asset thiếu, payload lớn hoặc mạng lỗi | UI/API xử lý rõ; không tải file hỏng dưới thông báo thành công. |

### SEC — Contract API, input và kiểm soát truy cập

Chuẩn bị: F1–F5; chỉ fixture an toàn.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): backend/tests/HttpTest.php; backend/tests/DirectoryBrowserTest.php; backend/tests/GitHubRepository/RepositoryAccessTest.php.

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| SEC-01 | P0 | Gửi request từ Host lạ, Origin lạ và trang web khác | `RequestGuard` chặn trước nghiệp vụ; cùng origin hợp lệ (`localhost`/`127.0.0.1`) vẫn được xử lý. |
| SEC-02 | P1 | Với từng route ở phụ lục: gửi đúng/sai HTTP method | Method đúng đi vào validation; sai trả 405 và header `Allow` đúng. |
| SEC-03 | P1 | POST sai `Content-Type`; JSON hỏng, thiếu field, null, sai kiểu, số vượt phạm vi | 415/400 phù hợp; lý do rõ, không 500 do input người dùng. |
| SEC-04 | P0 | Gửi body vượt 1 MiB; riêng analyze/export thử biên 32 MiB | 413 theo hằng `Request`; giới hạn lớn chỉ áp dụng hai route được phép. |
| SEC-05 | P0 | Path traversal (`..\`), symlink/junction ngoài root, ổ đĩa Windows ngoài `allowed_roots` (`D:\...`) và UNC path (`\\server\share`) | Chặn ở boundary; không đọc/ghi ngoài `allowed_roots`. |
| SEC-06 | P0 | Tên file/ref/remote có metacharacter hoặc bắt đầu dấu trừ | Git nhận argument literal đã kiểm duyệt; không thực thi lệnh ngoài ý muốn. |
| SEC-07 | P0 | Dữ liệu GitHub/source chứa HTML/script/URL scheme nguy hiểm | Escape/sandbox đúng ở code, diff, Markdown, tên repo, issue và tooltip. |
| SEC-08 | P0 | Giả owner/admin trong request, đổi repo/path của request hợp lệ | Backend tự kiểm tra quyền tài nguyên; không tin cờ quyền client. |
| SEC-09 | P0 | Đọc lỗi/log/session/cache/export để tìm credential fixture | Không log/hiển thị token; export chỉ chứa mã nguồn có chủ đích, không credential phiên. |
| SEC-10 | P1 | GitHub 401/403/404/422/429/5xx, timeout, JSON lỗi | Thông báo và retry phù hợp; tôn trọng giới hạn API, không tự ghi lặp. |
| SEC-11 | P1 | Binary download filename có CR/LF, Unicode và dấu ngoặc | Header an toàn, `Content-Type`/`Content-Disposition`/`nosniff` đúng, không header injection. |
| SEC-12 | P1 | Tệp/session config trên Windows không ghi được (read-only/thiếu quyền) hoặc dữ liệu phiên lỗi | Báo lỗi hành động thất bại; không im lặng bỏ qua hoặc làm người dùng tưởng đã lưu. |

### UX — Khả dụng, truy cập và kiểm thử đầu-cuối

Chuẩn bị: F1–F6.

Suite/nguồn liên quan (chưa khẳng định phủ hết ca): frontend/tests; kiểm thử thủ công trên trình duyệt Windows (Chrome/Edge/Firefox).

| ID | Ưu tiên | Bước / biến thể | Kết quả mong đợi |
|---|---|---|---|
| UX-01 | P1 | Dùng Tab/Shift+Tab/Enter/Escape ở dialog, dropdown và form | Focus nhìn thấy, thứ tự hợp lý; không kẹt bàn phím; đóng dialog trả focus phù hợp. |
| UX-02 | P1 | Đọc label/nút/icon bằng công cụ trợ năng; kiểm tra màu trạng thái | Có tên truy cập cho điều khiển; thông báo không chỉ dựa vào màu. |
| UX-03 | P1 | Zoom trình duyệt 200%, màn hình hẹp và chuỗi tiếng Việt dài | Không mất nút thao tác/xác nhận; cuộn vùng đúng, text không tràn phá layout. |
| UX-04 | P1 | Mất mạng rồi phục hồi giữa thao tác đọc/ghi | Giữ draft, nhả loading, retry có kiểm soát; ghi kết quả không rõ phải đối chiếu server. |
| UX-05 | P0 | E2E local: init → sửa → stage → commit → diff → restore | Nội dung/hash/status khớp Git CLI sau mỗi bước; không mất thay đổi chưa chọn. |
| UX-06 | P0 | E2E remote: đăng nhập → repo test → nhánh → issue → gửi tệp → History | Dữ liệu đối chiếu GitHub thật; ghi URL/SHA bằng chứng, không chỉ dựa toast. |
| UX-07 | P0 | E2E Analysis: commit → mở Analysis → zoom → chọn file → cuộn liên kết → đóng | Chạy 20 vòng trên trình duyệt Windows; không treo/mất click, document không trôi. |
| UX-08 | P1 | E2E xuất: quét fixture → sửa mô phỏng → xuất HTML → ngắt mạng → mở | Offline dùng đúng workspace đã xuất; repo trên đĩa giữ nguyên. |

## 4. Ma trận route API hiện có

Danh sách đối chiếu `ApiController::ROUTES` và `requireMethod` tại ngày cập nhật; không phải báo cáo đo coverage. Với **mỗi route**, chạy ca nhóm chức năng tương ứng cùng `SEC-01` đến `SEC-04`, `SEC-08`/`SEC-10` khi áp dụng: request hợp lệ, thiếu/sai input, sai method, chưa đăng nhập/thiếu quyền nếu cần, upstream lỗi, trạng thái UI sau lỗi. Endpoint không yêu cầu đăng nhập phải giữ khả năng truy cập hợp lệ của nó. Không gửi request ghi thật hàng loạt để kiểm tra ma trận.

| Route | Method hiện tại | Nhóm ca chức năng |
|---|---|---|
| `/api/check` | GET | ENV, SEC |
| `/api/explorer` | GET | HIS, RST |
| `/api/file/save` | POST | HIS, GIT, SEC |
| `/api/restore` | POST | RST |
| `/api/browse` | GET | ENV, SEC |
| `/api/pick-folder` | POST | ENV, SEC |
| `/api/init` | POST | GIT |
| `/api/identity` | GET/POST | GIT |
| `/api/status` | GET | GIT |
| `/api/add` | POST | GIT |
| `/api/commit` | POST | GIT |
| `/api/log` | GET | HIS |
| `/api/diff` | GET | HIS |
| `/api/blame` | GET | HIS |
| `/api/analysis/demo` | GET | SCAN, GRAPH, EXPORT |
| `/api/analysis/scan` | GET | SCAN, GRAPH, EXPORT |
| `/api/analysis/analyze` | POST | SCAN, GRAPH, EXPORT |
| `/api/analysis/export` | POST | SCAN, GRAPH, EXPORT |
| `/api/github/status` | GET | AUTH |
| `/api/github/login` | POST | AUTH |
| `/api/github/logout` | POST | AUTH |
| `/api/github/history-options` | GET | REMOTE |
| `/api/github/commit` | GET | REMOTE |
| `/api/github/commit-checks` | GET | REMOTE |
| `/api/github/commits` | GET | REMOTE |
| `/api/github/repos` | GET | REP |
| `/api/github/discover` | GET | REP |
| `/api/github/profile` | GET | REP |
| `/api/github/issues` | GET | ISS |
| `/api/github/issue` | GET | ISS |
| `/api/github/issues/options` | GET | ISS |
| `/api/github/issues/create` | POST | ISS |
| `/api/github/issues/update` | POST | ISS |
| `/api/github/issues/activity` | GET | ISS |
| `/api/github/issues/comment` | POST | ISS |
| `/api/github/issues/preview` | POST | ISS |
| `/api/github/labels` | GET | LBL |
| `/api/github/labels/create` | POST | LBL |
| `/api/github/labels/update` | POST | LBL |
| `/api/github/labels/delete` | POST | LBL |
| `/api/github/collaborators` | GET | COL |
| `/api/github/collaborators/add` | POST | COL |
| `/api/github/collaborators/remove` | POST | COL |
| `/api/github/collaborators/invitations/cancel` | POST | COL |
| `/api/github/branches` | GET | BR |
| `/api/github/branches/create` | POST | BR |
| `/api/github/branches/merge` | POST | BR |
| `/api/github/branches/rename` | POST | BR |
| `/api/github/branches/delete` | POST | BR |
| `/api/github/branches/default` | POST | BR |
| `/api/github/push-status` | GET | PUSH |
| `/api/github/push-preview` | POST | PUSH |
| `/api/github/push` | POST | PUSH |
| `/api/github/create` | POST | NEW |
| `/api/github/repo-options` | GET | NEW |
| `/api/github/fork-options` | GET | FORK |
| `/api/github/forks/create` | POST | FORK |
| `/api/github/forks/status` | GET | FORK |
| `/api/github/repo` | GET | REP |
| `/api/github/file` | GET | REP |
| `/api/github/clone` | POST | REP |
| `/api/github/zip` | GET | REP |
| `/api/github/device/start` | POST | AUTH |
| `/api/github/device/poll` | POST | AUTH |
| `/api/github/device/cancel` | POST | AUTH |

## 5. Khởi chạy và chạy suite trên Windows bằng XAMPP

Chạy trong **PowerShell** tại thư mục gốc dự án sau khi đã cài XAMPP (PHP 8.2+), Git for Windows và Composer (trỏ tới `C:\xampp\php\php.exe`). Các lệnh dưới là hướng dẫn; **không được coi là đã chạy trong lần soạn tài liệu**.

```powershell
# 1. Cài dependency (lần đầu hoặc sau khi thay đổi composer.json)
composer install

# 2. Khởi chạy ứng dụng bằng PHP của XAMPP (cách chuẩn, không cần bật Apache)
C:\xampp\php\php.exe -S localhost:8000 -t frontend/public backend/router.php

# (Tùy chọn) Cho phép mở repo ở các ổ đĩa khác trên Windows (phân cách bằng dấu ;)
$env:GIT_GUI_ALLOWED_ROOTS = "C:\Projects;D:\Repos"
C:\xampp\php\php.exe -S localhost:8000 -t frontend/public backend/router.php

# 3. Chạy suite Backend (PHPUnit) bằng PHP của XAMPP
C:\xampp\php\php.exe vendor\bin\phpunit

# 4. Chạy toàn bộ suite Frontend (cần cài Node.js trên Windows); dừng ngay khi có suite thất bại
Get-ChildItem frontend\tests\*.cjs | ForEach-Object {
  node $_.FullName
  if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}
```

Lưu ý riêng cho XAMPP trên Windows:
- Đảm bảo các extension cần thiết trong `C:\xampp\php\php.ini` đã được bật (`curl`, `mbstring`, `openssl`, `fileinfo`). Nếu thử quét/phân tích dự án lớn hoặc export 32 MiB, kiểm tra `post_max_size` (nên đặt từ `40M` trở lên) và `memory_limit`.
- Nếu muốn test qua **Apache** trong XAMPP Control Panel thay cho `C:\xampp\php\php.exe -S`, cần cấu hình VirtualHost có `DocumentRoot` trỏ tới `frontend\public` và rewrite mọi route `/api/...` về `backend\router.php`.
- Nếu thiếu runtime/Node.js/mạng/quyền mở cổng, ghi **Blocked**, không đánh dấu Pass.
- CI `.github/workflows/tests.yml` có chạy PHPUnit trên Windows (PHP 8.2/8.3); các suite frontend, kiểm thử thủ công trên trình duyệt Windows và GitHub thật cần có log chạy riêng.

## 6. Thứ tự chạy và đo hiệu năng

1. Smoke: ENV-01, GIT-01/GIT-09, HIS-03, AUTH-03, REP-08, PUSH-01, SCAN-01, GRAPH-01, EXPORT-06; ghi Blocked riêng nếu không có GitHub thật.
2. Toàn bộ P0, đặc biệt RST/PUSH/SEC; đối chiếu nội dung và quyền sau thao tác.
3. P1 trên trình duyệt chính (Chrome hoặc Edge trên Windows), sau đó kiểm tra chéo trình duyệt phụ (Firefox) và các biến thể token/policy.
4. Hồi quy E2E, xuất HTML offline và tương tác Inspector 20 vòng trên trình duyệt Windows; chạy lại ca thất bại và phần bị ảnh hưởng sau sửa.

Ghi cấu hình CPU/RAM, phiên bản Windows, phiên bản XAMPP/PHP, phiên bản trình duyệt, số node/edge, thời gian scan, thời gian phản hồi, frame/timer lag và bộ nhớ trước/sau 20 vòng. So sánh hai bản trên cùng fixture/máy, không dùng số đo trong nhật ký cũ làm SLA. Cửa sổ trình duyệt phải tiếp tục nhận click/đóng; treo hoặc mất tương tác là Fail. Nếu cần SLA định lượng về độ mượt/thời gian quét, thống nhất ngưỡng trước khi nghiệm thu; hiện tài liệu không tự đặt giới hạn chưa được duyệt.

## 7. Ghi kết quả và báo lỗi

Lưu bản kết quả riêng cho mỗi commit/môi trường. Một ID có thể có nhiều dòng biến thể (theo trình duyệt hoặc chế độ `php.exe -S` / Apache); không chỉnh trạng thái kế hoạch thành bằng chứng đã chạy.

| Run ID | Commit | Case ID + biến thể | Windows / XAMPP PHP / Trình duyệt | Fixture | Trạng thái | Thực tế | Bằng chứng / bug | Người chạy / ngày |
|---|---|---|---|---|---|---|---|---|
| Điền khi chạy | SHA commit | Ví dụ GRAPH-08 / Chrome | Ví dụ Win 11 / XAMPP PHP 8.2 / Chrome | Mã fixture | Not run | Chưa thực hiện | Chưa có | Chưa có |

Mẫu bug: tiêu đề; case/biến thể; commit; phiên bản Windows/XAMPP/PHP/Git for Windows/trình duyệt; điều kiện đầu vào; bước tái hiện; mong đợi; thực tế; mức độ; tần suất; log/screenshot/video đã che token và dữ liệu cá nhân. Với lỗi dữ liệu thêm snapshot trước/sau; với request ghi timeout ghi rõ kết quả remote đã được kiểm tra hay chưa. Với Inspector ghi mức zoom trình duyệt/Windows scaling, tọa độ/zoom canvas, cách click và còn pointer capture hay không.

## 8. Những phần cần xác minh tiếp trên Windows (XAMPP)

- GitHub thật: quyền Checks, lịch sử merge/tệp lớn, tìm kiếm public, fork/policy org, Collaborators và issue metadata. Mock qua không chứng minh API thật qua.
- Tương tác Inspector trên trình duyệt Windows: luồng commit → Analysis → zoom → chọn node → cuộn/hover liên kết cuối → đóng lặp 20 vòng.
- Đặc thù Windows: hộp thoại chọn thư mục Windows Explorer (qua PowerShell), đường dẫn tiếng Việt/khoảng trắng, phân quyền nhiều ổ đĩa với `GIT_GUI_ALLOWED_ROOTS` (dấu `;`), xử lý CRLF của Git for Windows và tên tệp tải về.
- Chế độ Apache trong XAMPP (nếu sử dụng): xác minh VirtualHost/rewrite `/api/...` về `backend/router.php` và giới hạn `post_max_size` trong `php.ini`.
- Tài liệu này chưa chạy thêm test, chưa tạo/sửa dữ liệu GitHub thật và không thay đổi source/schema/dependency. Việc thu gọn kế hoạch kiểm thử không đóng các mục đang chờ xác minh trong nhật ký.
