# Tiến độ Git GUI

## Đã xong

- Mở rộng tab **GitHub** (`#side-github`, `manage-github.js`) và backend (`backend/src/GitHub/Repositories/`, `backend/src/Git/Remote/SyncRemoteRepository.php`) thêm 4 API `/api/github/repos`, `/api/github/clone`, `/api/github/publish`, `/api/remote/sync` để xem danh sách repo GitHub, clone repo về thư mục được phép, đăng repo local lên GitHub và chạy `fetch`/`pull`/`push` ngay trong app.

- Đóng gói toàn bộ dự án (Git GUI + Phân tích Codebase + Đăng nhập/Đăng xuất GitHub qua `gh`) vào Docker image `git-gui:latest`. Cập nhật `Dockerfile` (cài `git`, `gh`, `ca-certificates`, cấu hình `post_max_size=40M`/`memory_limit=256M`, `HEALTHCHECK`, bỏ `zenity` không dùng trong container headless), `compose.yaml` (hỗ trợ `PORT`, `GITHUB_CLIENT_ID`, `GIT_GUI_ALLOWED_ROOTS`, lưu cả `gitconfig` và phiên GitHub vào volume `git-config`), `.dockerignore` và `README.md`. Đã build thành công `git-gui:latest`, chạy toàn bộ 52 test PHPUnit (365 assertion) với user `1000:1000` và smoke test HTTP thật (`/`, `/analysis/index.html`, `/api/check`, `/api/analysis/scan`, `/api/github/status` trả `cliAvailable: true`) bên trong container đều qua.

- Tích hợp trực tiếp GitHub CLI (`gh auth login --web` qua `backend/src/GitHub/GitHubCliClient.php`) làm phương thức đăng nhập trình duyệt mặc định: bấm **Đăng nhập bằng trình duyệt** sẽ nhận ngay mã 8 ký tự và mở `github.com/login/device` mà không cần tạo OAuth App / Client ID, tự lưu phiên cách ly trong `~/.config/git-gui/gh` và hỗ trợ đăng xuất sạch. Vẫn giữ OAuth Device Flow (`GITHUB_CLIENT_ID`) và PAT làm phương án dự phòng khi máy không có `gh`.

- Chuyển chức năng đăng nhập GitHub sang luồng đăng nhập trình duyệt (GitHub OAuth Device Flow giống GitHub CLI: xin mã xác nhận một lần, mở `github.com/login/device`, tự động poll trạng thái, hỗ trợ `GITHUB_CLIENT_ID` hoặc nhập Client ID lưu cục bộ ngoài repo, giữ thêm tùy chọn PAT dự phòng và nút Đăng xuất).

- Thêm chức năng đăng nhập và đăng xuất GitHub (Personal Access Token) vào đúng vị trí biểu tượng thứ 5 dưới Phân tích Codebase (`backend/src/GitHub/`, 3 API `/api/github/{status,login,logout}`, lưu phiên ngoài repo với quyền `0600` không trả lại token về frontend, tùy chọn đồng bộ `user.name`/`user.email` sang Git config, và giao diện trong `#side-github` + `frontend/public/github/manage-github.js`).

- Thêm biểu tượng thứ 5 (`upcoming` / `#side-upcoming`) ngay bên dưới biểu tượng Phân tích Codebase trên thanh điều hướng để chờ tính năng tiếp theo.

- Khôi phục đầy đủ giao diện frontend phân tích codebase (`frontend/public/analysis/`, 19 tệp phẳng, 0 thư mục con) cùng tích hợp iframe toàn chiều ngang trong Git GUI (mặc định tự quét repo đang mở, nhắc mở repo khi chưa có, kèm sửa vùng bấm node/folder và `ResizeObserver`).

- Gỡ phần frontend `frontend/public/analysis/` và giữ sẵn khung chờ ở tab Phân tích Codebase bên dưới History để nhóm frontend triển khai giao diện nối với 4 API backend (`/api/analysis/{demo,scan,analyze,export}`). Ghi báo cáo phần backend vào `plase5/report.vy.md`.

- Xóa thư mục `analyis_codebase/` gốc bên ngoài sau khi xác nhận không còn tham chiếu; 45 test PHPUnit (303 assertion) vẫn qua.

- Gỡ sidebar trung gian `#side-analysis` và ẩn `.sidebar` khi mở tab Phân tích Codebase để sơ đồ Codebase Constellation dùng toàn bộ chiều ngang không gian làm việc.

- Tab Phân tích Codebase mặc định tự quét repo đang mở; khi chưa mở repo nào sẽ hiển thị màn hình nhắc mở repository kèm nút **Mở thư mục…** thay vì tự tải dự án mẫu.

- Sửa lỗi khó/không bấm được vào node và folder trên sơ đồ Codebase Constellation khi thu nhỏ (vùng bấm trước đây co về ~4px ở `zoom = 0.18`, ngưỡng rung chuột 3px bị hiểu nhầm thành kéo, và kích thước canvas trong iframe chưa có `ResizeObserver`). Đổi hit-test sang hệ tọa độ màn hình (16px cho node, 22px cho folder hub), hỗ trợ bấm trực tiếp vào vùng bao (hull) của folder, tăng ngưỡng kéo lên 6px, đồng bộ kích thước canvas tự động và mở Inspector khi bấm folder ở cây thư mục. Kiểm tra giả lập Node.js ở `zoom = 0.18` và 45 test PHPUnit (303 assertion) đều qua.

- Tích hợp `analyis_codebase` (Codebase Constellation) vào mục chức năng bên dưới History, tách riêng backend phẳng (`backend/src/CodebaseAnalysis/`, 15 tệp, không thư mục con) và frontend phẳng (`frontend/public/analysis/`, 19 tệp, không thư mục con), giữ nguyên thư mục gốc `analyis_codebase/`. Nối 4 API `/api/analysis/{demo,scan,analyze,export}` vào `ApiController` (dùng chung `PathGuard`, hỗ trợ payload 32 MB riêng cho `analyze`/`export` và tái dùng `fetch` của cửa sổ cha cho phiên desktop). Kiểm tra cấu trúc phẳng, cú pháp PHP/JS/ESM và 45 test PHPUnit (303 assertion) đều qua.

- Thêm nút và khung sidebar chờ chức năng tiếp theo (`upcoming` / `#side-upcoming`) ngay bên dưới History trong thanh điều hướng và sidebar.

- Sửa ô chọn nền trắng trong dark mode WebView bằng color-scheme theo theme và giao diện select tùy chỉnh màu nền, chữ, mũi tên.

- Bổ sung Zenity vào gói desktop và thêm thư mục công cụ đi kèm vào PATH của backend. Bản desktop có thể tìm trình chọn thư mục khi mở ngoài nix develop.

- Thêm bản desktop Tauri cho Linux x86_64. WebView mở frontend từ tiến trình PHP riêng trên loopback. API desktop yêu cầu mã phiên, và tiến trình PHP được dừng khi thoát. Gói đã build, giải nén và chạy được PHP cùng Composer autoload. Bộ PHPUnit đạt 39 test và 279 assertion, gồm kiểm tra mã phiên và Origin.

- Bỏ nút Xem diff và các nút Đặt làm A, Đặt làm B, Khôi phục repo khỏi kết quả xem commit. Đổi commit trong ô chọn tự tải lại kết quả.

- Ẩn ô Chỉ tệp đang chọn khi mở một commit từ Lịch sử. Chế độ so sánh A/B vẫn có bộ lọc này.

- Cây khôi phục dùng hai trạng thái tích và không tích. Tích thư mục chọn toàn bộ ô con. Bỏ tích một tệp sẽ bỏ tích thư mục cha và giữ các tệp khác đã chọn.

- Thêm chế độ Khôi phục nhiều tệp với cây tích chọn tệp và thư mục. Hộp xác nhận liệt kê đường dẫn. Backend kiểm tra toàn bộ nhóm trước một lệnh Git. Kiểm tra giả lập chọn thư mục và 38 test PHPUnit với 276 assertion đều qua.

- Thay ô Lọc tệp trong So sánh bằng ô tích Chỉ tệp đang chọn. Bật hoặc tắt sẽ tải lại kết quả. Kiểm tra giả lập và 37 test PHPUnit đều qua.

- Kết quả So sánh chia theo từng tệp có thể thu gọn. Mỗi tệp hiển thị hai cột Trước và Sau, số dòng và phần thêm/xóa. Kiểm tra giả lập diff nhiều tệp, tệp mới và tệp nhị phân cùng 37 test PHPUnit đều qua.

- Hai ô commit A/B dùng danh sách xổ xuống với mã ngắn và tiêu đề. Có mục nhập mã khác cho commit ngoài danh sách. Kiểm tra giả lập và 37 test PHPUnit đều qua.

- Tab So sánh mở sẵn hai ô commit A và B, gợi ý từ lịch sử repo và tự tải diff khi chọn đủ hai mã. Kiểm tra giả lập luồng chọn và 37 test PHPUnit đều qua.

- Gỡ hai nút Khôi phục tệp và Chép đường dẫn khỏi vùng xem mã.
- Bỏ nút Blame theo dòng, khoảng dòng và nút Tải khỏi vùng mã. Giao diện hiện tác giả, commit và tiêu đề khi rê chuột hoặc bấm dòng mã. Thông tin blame được tải một lần khi tương tác với tệp.

- Tách HTML frontend thành bốn vùng trong `frontend/views/`. So sánh đầu ra PHP trước và sau cho kết quả giống hệt. Kiểm tra cú pháp PHP và 37 test PHPUnit đều qua.

- Nhập hai tệp frontend từ bản UX/UI trong `Git-Gui-UX-UI-tr-/`. Tách CSS và chia JavaScript theo mở repo, thay đổi, lịch sử và thao tác tệp. Giữ backend chính và nối xem diff của một commit bằng hash đầy đủ.
- Kiểm tra cú pháp PHP và JavaScript, 37 test PHPUnit với 260 assertion, thứ tự tải script, yêu cầu diff theo commit và luồng mở trình chọn trên web khi API trả 501. Hai luồng frontend được kiểm tra trong Node.js với DOM và API giả lập.

- Tách thao tác thư mục trên máy vào `Machine`, gom thao tác Git và kiểu kết quả theo tính năng trong `Git`, giữ điều phối API trong `Http`.
- Tách `Machine/Directories` và `Machine/FolderPicker`, đồng thời chuyển chức năng xem tác giả từng dòng vào `Git/Blame`.
- Cập nhật namespace, router, controller, kiểm thử hiện có và sơ đồ thư mục.
- Kiểm tra PSR-4, cú pháp PHP, 36 test PHPUnit (252 assertion) và 5 tình huống gọi router qua PHP CLI.
- Sau lần chia nhỏ, chạy lại kiểm tra PSR-4, cú pháp PHP, 36 test PHPUnit và gọi `/api/browse` qua router bằng PHP CLI.
- Cập nhật `huongdan.md` và ghi kết quả kiểm thử vào `phase3/report.linh.md`. Lần chạy lại đạt 36 test PHPUnit và 5 tình huống router qua PHP CLI.
- Thêm Zenity vào Nix dev shell. Khi Zenity không kết nối được với màn hình, API trả 501 để giao diện mở trình chọn thư mục trên web. Test phân biệt lỗi mở màn hình với thao tác hủy. PHPUnit đạt 37 test, 260 assertion. Đã xác nhận Zenity thật trả 501 qua PHP trong môi trường không kết nối được với màn hình.

## Đang làm

Không có mục đang làm.

## Tiếp theo

Thử chạy gói desktop và kiểm tra WebView, Git và hộp thoại chọn thư mục trong phiên đồ họa Linux. Phiên kiểm thử hiện tại không khởi tạo được GTK. Smoke test HTTP vẫn cần môi trường cho phép mở cổng localhost.

## Môi trường desktop NixOS

Đã bổ sung Rust/Cargo, pkg-config, GTK, WebKitGTK, glib-networking và hook môi trường đồ họa vào flake. Lock dùng revision NixOS 26.11 có sẵn trong cấu hình hệ thống. Kiểm tra cú pháp Nix qua, nhưng nix develop bị chặn truy cập Nix daemon trong phiên agent nên chưa xác nhận build bằng flake mới.

Đóng gói thêm Git dự phòng cùng helpers và templates. GitLocator ưu tiên Git trong PATH trước khi chọn Git đi kèm. Thêm kiểm thử hai trường hợp và giữ hành vi đường dẫn Git cấu hình rõ ràng.

Explorer dùng SVG tệp/ngôn ngữ và thư mục từ vscode-icons 13.0.0 có sẵn trong extension VS Code trên máy. Lưu nguồn và giấy phép cạnh tài nguyên. Kiểm tra ánh xạ tên tệp, đuôi tệp, icon mặc định và 40 test PHPUnit đều qua. Chưa kiểm tra giao diện thật và chưa build lại gói desktop cho thay đổi icon.

Thêm Highlight.js 11.0.1 chạy offline và CSS bảng màu Dracula cho Code và hai cột diff. Tô toàn văn bản trước khi chia dòng để giữ comment nhiều dòng. Đã kiểm tra HTML được escape, span cân bằng, cú pháp và 40 test PHPUnit. Ngôn ngữ chưa có grammar dùng văn bản thường, diff có thể thiếu ngữ cảnh ngoài patch. Chưa thử giao diện thật hoặc build lại gói desktop cho thay đổi này.

Đã build lại gói release Linux x86_64 chứa icon vscode-icons và tô cú pháp Dracula. Kiểm tra danh sách archive xác nhận có icon, Highlight.js, CSS Dracula, Git và Zenity. Chưa chạy WebView trên phiên đồ họa thật.

Sửa lỗi History gọi filter_var không tồn tại do PHP desktop dùng -n. Gói mới kèm filter.so khi PHP chưa tích hợp filter, tạo php.ini riêng và đặt extension_dir theo vị trí runtime để chạy sau giải nén. Đã kiểm tra query limit bằng PHP tối giản có filter và 40 test PHPUnit qua.
