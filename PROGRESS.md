# Tiến độ Git GUI

## Đã xong

- Thêm menu mũi tên cạnh **Close issue** cho chủ repo theo ảnh: Draft/Backlog/Todo/In progress/In review (khóa trạng thái hiện tại), nhóm **Close issue as** có Done/Not planned/Duplicate và dấu tích. Trạng thái mở cập nhật ngay; Done/Not planned chọn hành vi nút đóng, Duplicate yêu cầu số issue gốc rồi backend đổi sang ID GitHub; chặn tự trùng, PR, số/giá trị sai và tài khoản không phải owner kể cả admin. Tái dùng API update, giữ draft bình luận, khóa gửi lặp, xử lý lỗi/phản hồi cũ; repo không hỗ trợ planning statuses vẫn đóng Done/Not planned/Duplicate bằng state_reason. 204 test PHPUnit (1276 assertion), tám bộ frontend, cú pháp PHP/JS và render HTML qua. Firefox với API giả lập kiểm tra menu chủ repo/ẩn cho người khác, đổi Todo, chọn và đóng Not planned, Duplicate số sai/hợp lệ và mở lại đều qua; chưa ghi lên GitHub thật, thử WebView hoặc build lại gói.

- Trang chi tiết khi bấm issue theo ảnh: tiêu đề/số issue, trạng thái thực, New issue/chỉnh sửa, khung tác giả–nội dung, avatar có dự phòng, timeline giao việc/đóng/mở lại/label/bình luận với Load more/thử lại. Thêm ô Add a comment Markdown Write/Preview/thanh định dạng/Ctrl+Enter, chặn gửi lặp, giữ draft khi lỗi/đóng mở issue và bỏ phản hồi cũ khi chuyển trang. Thêm `GET /api/github/issues/activity` và `POST /api/github/issues/comment` qua service `Issues/Discussion`, kiểm tra input/quyền archived/locked/loại bỏ PR; vẫn dùng iframe sandbox và sanitize Markdown. Backend xác định `isOwner` theo login chủ repo, sidebar chỉ hiện cho chủ repo (không hiện cho tác giả/cộng tác viên/admin khác); metadata sửa qua form cũ, participants theo lịch sử đã tải, công cụ Fields/Relationships/Development/Notifications/quản trị nâng cao mở GitHub; không có Projects/Milestone. 199 test PHPUnit (1158 assertion), tám bộ frontend, cú pháp PHP/JS và render HTML qua. Firefox thật với API giả lập kiểm tra sidebar chủ repo/người khác, timeline load-more/retry, comment thành công/lỗi/gửi lặp, Preview cách ly script, đóng/mở giữ draft, menu metadata và bố cục hẹp đều qua. Chưa ghi issue/bình luận GitHub thật, thử WebView hay build lại gói desktop/Docker.

- Thêm nút **Status** bên trái Title trong form tạo issue theo ảnh: icon trạng thái, menu Draft/Backlog/Todo/In progress/In review, dấu tích lựa chọn, mặc định Backlog; dùng chung cơ chế đóng menu bằng Escape/bấm ngoài và giữ lựa chọn khi gửi lỗi. Đọc `planning-statuses` của repo, giải thích khi chưa hỗ trợ/thiếu quyền; validate quyền và giá trị ở backend rồi gửi `status` qua API tạo issue. Không gửi status khi API không hỗ trợ, không đổi form sửa/đóng/mở issue. Cập nhật README; tám bộ frontend, 187 test PHPUnit (1034 assertion), cú pháp PHP/JS và render HTML qua. Chưa thử GitHub thật, kiểm tra trực quan WebView hoặc build lại gói desktop/Docker.

- Chỉnh form tạo/sửa issue theo ảnh tham chiếu: sidebar chỉ có Assignees, Labels và Type, không thêm Projects/Milestone. Menu popup có tìm kiếm, chọn nhiều assignee/label, màu và mô tả label, chọn một Type kèm mô tả; hiển thị lựa chọn, tự đóng menu khác, focus tìm kiếm, Escape/bấm ngoài đóng. Giữ luồng API, quyền và draft hiện có; bố cục tối, textarea lớn, nút Create xanh và giao diện hẹp. Tám bộ kiểm thử frontend, 184 test PHPUnit (989 assertion), cú pháp JS/PHP và render HTML đều qua. Chưa kiểm tra trực quan trên trình duyệt/WebView, chưa tạo issue trên GitHub thật hoặc build lại gói desktop/Docker.

- Triển khai **Issue / Labels** theo luồng GitHub trong repo đang xem: danh sách issue có tìm kiếm phía GitHub, bộ lọc Open/Closed, Author/Labels/Assignees/Types, sắp xếp và phân trang; bỏ PR và kết quả khác repo khỏi danh sách. Form tạo/sửa có title, mô tả Markdown với thanh định dạng Write/Preview, Create more, Assign yourself, chọn nhiều label/assignee và Issue Types thực tế của repo. Xem chi tiết và đóng/mở lại issue; giữ draft khi API lỗi, chặn gửi lặp và không bỏ qua metadata đã chọn nếu quyền/lựa chọn không còn khả dụng. Labels có tìm kiếm, Active/Archived, màu tương phản, tạo/sửa tên/mô tả/màu, archive/unarchive và xóa có xác nhận. Tách data access xác thực/permission dùng chung ở `GitHub/Repository`, các service theo `GitHub/Issues` và `GitHub/Labels`, tái dùng phiên PAT/OAuth/gh; kiểm tra quyền tác giả/ghi repo/archived và validate dữ liệu. Markdown dùng GitHub GFM, hiển thị trong iframe sandbox/CSP, loại script và link nguy hiểm. 184 test PHPUnit (989 assertion), tám kiểm thử frontend, cú pháp PHP/JS và render HTML đều qua; Firefox thật với API giả lập kiểm tra tạo lỗi giữ draft, metadata, Preview cách ly script, tạo/sửa/đóng/mở issue và tạo/archive/xác nhận-hủy xóa label đều qua. Chưa ghi issue/label lên GitHub thật hoặc build lại gói desktop/Docker.

- Thêm **Đặt làm mặc định** ở mỗi dòng trong màn hình Branch, có hộp xác nhận nhánh hiện tại → nhánh mới, vô hiệu hóa cho nhánh đã mặc định hoặc tài khoản không có quyền admin. Thêm service `SetDefaultBranch`, `POST /api/github/branches/default` và hỗ trợ PATCH có JSON body ở cả cURL/stream transport để cập nhật duy nhất `default_branch` trên GitHub. Kiểm tra quyền admin, nhánh tồn tại, tên hợp lệ và repository không archived; không gửi PATCH nếu nhánh đã mặc định. Sau thành công tải lại danh sách, cập nhật badge và hạn chế Đổi tên/Xóa theo mặc định mới. 149 test PHPUnit (778 assertion), bảy kiểm thử frontend, cú pháp PHP/JS và render HTML đều qua; bao gồm quyền thiếu, nhánh thiếu, nhánh được bảo vệ, trạng thái không đổi, lỗi policy và xác nhận/hủy trên giao diện. Chưa đổi nhánh mặc định trên GitHub thật, chưa thử WebView hoặc build lại gói.

- Triển khai nút **Branch** trong repo GitHub: màn hình danh sách có tìm không dấu, tạo nhánh từ nhánh gốc, gộp nguồn → đích có tìm kiếm và xác nhận, mỗi dòng có Đổi tên/Xóa với hộp xác nhận. Nhánh mặc định/được bảo vệ không được xóa; đổi tên nhánh này cần admin. Backend `GitHub/Branches/` tách data access và từng service, đọc đủ các trang nhánh, tái dùng phiên PAT/OAuth/gh, kiểm tra quyền ghi/archived và tên nhánh trước khi thao tác. API `GET /api/github/branches`, `POST /api/github/branches/{create,merge,rename,delete}`; báo lỗi trùng tên, thiếu quyền hoặc xung đột gộp, không force/ghi lại lịch sử. Sau thao tác cập nhật lựa chọn của chi tiết repo/Push, chuyển về nhánh mặc định nếu xóa nhánh đang xem. Giữ tương thích khung README hiện có khi quay lại repo. 142 test PHPUnit (732 assertion), bảy kiểm thử frontend, cú pháp PHP/JS và render HTML đều qua; Firefox thật kiểm tra form/tìm nhánh/xác nhận/gộp lỗi/đổi tên/xóa/quyền chỉ đọc với API giả lập đều qua. Chưa thao tác ghi lên GitHub thật hoặc build lại gói desktop/Docker.

- Sửa việc không gửi lại cùng bộ code sang nhánh khác: nút mở Push không bị khóa chỉ vì nhánh hiện tại đã đồng bộ, trạng thái và nhánh mặc định lấy theo nhánh GitHub đang xem. Nút xác nhận gửi vẫn chỉ bật khi có tệp khác biệt được chọn. Bản xem trước liệt kê các tệp có trên nguồn và khác đích (kèm tệp bị xóa có căn cứ từ lịch sử chung), không chỉ những tệp mới so với tổ tiên chung; giữ tệp chỉ có trên remote nếu không được chọn. Chọn tệp là yêu cầu thay đúng đường dẫn bằng nội dung nguồn, không còn chặn do khác biệt lịch sử ở đường dẫn đó; vẫn dừng nếu remote tip thay đổi sau bản xem trước, giữ lịch sử đích và không force push. Đã kiểm thử gửi cùng bộ code sang hai nhánh liên tiếp khi main đã đồng bộ, nhánh đích có nội dung khác dù nguồn không đổi từ tổ tiên chung, thay tệp được chọn/bảo toàn tệp khác và remote đổi sau preview. 104 test PHPUnit (601 assertion), sáu kiểm thử frontend và cú pháp PHP/JS đều qua. Chưa thử GitHub thật/WebView hoặc build lại gói.

- Bỏ yêu cầu có lịch sử chung khi Push các tệp được chọn. `merge-base` không tìm thấy tổ tiên chung (exit 1) sẽ so sánh từ cây rỗng để liệt kê các tệp có trên nguồn và khác nhánh đích; lỗi Git thực sự vẫn được báo. Với hai lịch sử khác nhau, tệp được chọn thay nội dung cùng đường dẫn trên đích, không xóa tệp chỉ có trên remote hoặc đưa lịch sử nguồn vào remote. Commit mới vẫn nối tiếp tip nhánh đích, không force push, giữ nguyên HEAD/index/worktree trên máy và kiểm tra tip không đổi trước khi gửi. Kiểm thử hai repo độc lập xác nhận thay đúng tệp, giữ tệp remote không chọn, giữ lịch sử nhánh đích và tiếp tục liệt kê phần chưa gửi; 101 test PHPUnit (581 assertion), kiểm thử frontend Push/cây chọn và cú pháp PHP đều qua. Chưa push lên GitHub thật hoặc build lại gói.

- Thêm tìm kiếm trong cả hai hộp chọn nhánh: chi tiết repo GitHub và nhánh đích Push. Danh sách xổ xuống có ô lọc không phân biệt hoa/thường hoặc dấu tiếng Việt, đánh dấu nhánh đang chọn, giữ nguyên tên gốc khi đổi nhánh và báo khi không có kết quả. Dùng lại select hiện có làm nguồn dữ liệu để giữ luồng tải repo/preview/khóa khi đang push; hỗ trợ Enter chọn, ArrowDown tới kết quả, Escape đóng và bấm ngoài để đóng. Kiểm tra Firefox headless thật cho cả hai vị trí (lọc không dấu, chọn tên Unicode/có slash, bàn phím, trạng thái disabled và hiển thị ký tự đặc biệt an toàn), sáu kiểm thử frontend, 100 test PHPUnit (566 assertion) và cú pháp JS/render PHP đều qua. Chưa thử WebView hoặc build lại gói desktop/Docker.

- Tách khung tài liệu ở trang chi tiết repo GitHub thành hai tab **README** và **Giấy phép**. README giữ nội dung riêng; tab Giấy phép tải tệp LICENSE/LICENCE/COPYING/UNLICENSE theo đúng nhánh đang chọn qua API đọc tệp hiện có, lưu cache theo lần mở trang và cho thử lại khi tải lỗi. Tab không có tệp được vô hiệu hóa, có hỗ trợ phím mũi tên/Home/End, nội dung hiển thị dạng văn bản an toàn và bỏ phản hồi cũ khi chuyển repo/nhánh. Kiểm thử tab/tải lỗi/cache/bàn phím/chuyển repo, bốn bộ frontend hiện có, cú pháp PHP/JS, render HTML và 100 test PHPUnit (566 assertion) đều qua. Chưa kiểm tra thay đổi này trong WebView thật hoặc build lại gói.

- Thêm **1 tệp / Toàn bộ tệp / Nhiều tệp** dưới ô nội dung commit trong Push. Chế độ nhiều tệp tái dùng cây tích chọn của Khôi phục: chọn thư mục tích tất cả con, có thể bỏ chọn từng tệp, hiển thị số tệp đã chọn và khóa gửi khi chưa chọn hoặc chọn tệp xung đột remote. Danh sách lấy từ các thay đổi đã commit, không lấy thay đổi chưa commit/stage. Backend tạo commit riêng có cha là nhánh đích, chỉ chép các đường dẫn được chọn qua index tạm; không đưa commit nguồn/tệp không chọn vào lịch sử remote, không thay HEAD/index/worktree trên máy và không force push. Kiểm tra lại HEAD, remote tip, danh sách tệp hợp lệ, xung đột và ảnh hưởng ngoài lựa chọn trước khi gửi. Gửi nhiều đợt chỉ liệt kê các thay đổi còn lại; nếu sửa tiếp tệp đã gửi, cần đồng bộ lịch sử trước. Đã kiểm thử tệp thêm/xóa/nhị phân, tên tệp literal, đổi file thành thư mục, chọn thiếu/sai, remote từ chối, nhánh mới, bảo toàn trạng thái trên máy và lịch sử không được chọn. 100 test PHPUnit (566 assertion), bốn kiểm thử frontend, cú pháp PHP/JS và render HTML đều qua. Firefox headless thật kiểm tra chọn thư mục/bỏ tích tệp/sửa message/payload với API giả lập đều qua. Chưa gửi lên GitHub thật hoặc build lại gói desktop/Docker.

- Ô nội dung trong Push chỉ hiển thị message commit gần nhất và cho sửa. Nếu đổi message, sửa riêng message HEAD bằng `commit --amend --only` trước khi push: giữ nguyên cây tệp, cha của commit và index đang stage; không sửa các commit trước đó. Giữ nguyên message thì không amend. Vẫn kiểm tra HEAD/remote khớp bản xem trước, không force push; nếu remote từ chối sau amend, báo rõ commit đã sửa vẫn ở trên máy. Kiểm thử thành công, message không đổi/rỗng, stage không bị cuốn theo và remote từ chối đều qua; tổng 88 test PHPUnit (519 assertion), ba kiểm thử frontend, cú pháp PHP/JS và render HTML đều qua. Chưa thử GitHub thật/WebView hoặc build lại gói.

- Sửa lỗi Push `missing config value GIT_CONFIG_VALUE_1`: PHP bỏ biến môi trường có giá trị rỗng khiến Git không đọc được cấu hình credential helper, chặn tải bản xem trước/nội dung commit. Chuyển giá trị helper rỗng sang chuỗi `GIT_CONFIG_PARAMETERS` có trích dẫn; token vẫn truyền riêng qua môi trường, không ghi vào config. Đã tái hiện lỗi bằng Git thật trước khi sửa, bổ sung kiểm thử runner và đọc preview với chính môi trường xác thực từ resolver. Thêm nhãn chỉ đọc và gợi ý ở ô nội dung commit để rõ luồng đã chọn: sửa commit ở Changes. PHPUnit 84 test (507 assertion) và ba kiểm thử frontend đều qua. Chưa thử lại với tài khoản GitHub thật hoặc WebView.

- Đổi ô nhập nhánh đích ở màn hình Push thành select liệt kê sẵn các nhánh GitHub và nhánh nguồn trên máy, mặc định chọn nhánh nguồn. Chọn nhánh khác tự tải lại bản xem trước, khóa nút gửi trong khi kiểm tra. Kiểm thử frontend danh sách nhánh/chọn nhánh, cú pháp PHP/JS và 83 test PHPUnit (496 assertion) đều qua. Chưa kiểm tra WebView thật hoặc build lại gói.

- Triển khai luồng **commit ở Changes → Push**: khi xem repo GitHub, nút Push bật nếu repo trên máy có remote push khớp và commit chưa gửi (dựa trên remote ref lưu trên máy). Mở màn hình Push thay vùng chi tiết repo; tự lấy nhánh nguồn làm nhánh đích mặc định, gợi ý nhánh GitHub, xem nội dung đầy đủ các commit chỉ đọc và danh sách tệp. Bản xem trước tải trạng thái remote thật; xác nhận sẽ kiểm tra lại HEAD/nhánh đích, chỉ push fast-forward, không force/amend hoặc tạo commit mới. Phiên GitHub/PAT/gh được tái dùng qua header môi trường tạm, không lưu token vào config. Thêm `GET /api/github/push-status`, `POST /api/github/push-preview`, `POST /api/github/push`. Kiểm thử Git thật với bare remote tạm (thành công, nhánh mới, lịch sử phân kỳ, thay đổi HEAD, lỗi remote), kiểm thử gh remote/session và các luồng frontend đều qua; PHPUnit đạt 83 test (496 assertion). Chưa push lên GitHub thật, chưa thử WebView hoặc build lại gói desktop/Docker.

- Khi mở một repository, giữ sidebar và thông tin tài khoản nhưng thay nhóm **Tạo repo / Tìm repo / Đăng xuất** bằng **Push / Branch / Issue / Manage**. Quay lại danh sách hiện lại nhóm nút tài khoản. Bốn nút mới hiện để disabled, chờ triển khai chức năng. Kiểm tra chuyển nhóm nút bằng `frontend/tests/github-sidebar.cjs`, luồng tạo repo, cú pháp PHP/JS và 72 test PHPUnit (461 assertion) đều qua; chưa kiểm tra WebView thật hoặc build lại gói.

- Chuyển **Tạo repo** từ liên kết ngoài sang form ngay trong tab GitHub theo ảnh tham chiếu: Owner là tài khoản đã đăng nhập, tên/mô tả (350 ký tự), Public/Private, README, mẫu .gitignore/license lấy trực tiếp từ GitHub, SHA-1/SHA-256 (Preview). Thêm `POST /api/github/create`, `GET /api/github/repo-options`, service tạo repo và đọc tùy chọn; tái dùng phiên PAT/OAuth/gh, token chỉ dùng nội bộ backend. Thành công tải lại danh sách và mở repo mới, lỗi giữ nguyên dữ liệu để sửa; chặn gửi lặp. Đã render HTML bằng PHP, kiểm tra cú pháp PHP/JS, chạy 72 test PHPUnit (461 assertion) và `node frontend/tests/create-repository.cjs` đều qua. Chưa tạo repo thật, chưa kiểm tra giao diện WebView hoặc build lại gói desktop/Docker.

- Thêm hai nút dưới thông tin tài khoản GitHub: **Tạo repo ↗** mở `https://github.com/new` trong trình duyệt và **Tìm repo** quay về danh sách repository, focus ô tìm kiếm hiện có. Tái dùng giao diện và bộ lọc hiện có, chỉ hiện khi đã đăng nhập. Kiểm tra cú pháp PHP/JS, kiểm tra luồng bằng Node.js với DOM giả lập và 55 test PHPUnit (422 assertion) đều qua. Chưa kiểm tra giao diện trên WebView thật.

- Nâng cấp nút `<> Code` trong trang chi tiết repo GitHub thành menu 2 nút **Clone** và **Tải ZIP** theo đúng nhánh đang chọn (`POST /api/github/clone`, `GET /api/github/zip`, `backend/router.php`, `ReadGitHubRepository.php`, `manage-github.js`): bấm **Clone** tự động `git clone --branch <nhánh> --single-branch` thẳng vào thư mục `Downloads/<repo>-<nhánh>` (hỗ trợ cả repo private qua `GIT_CONFIG_*` không lưu token vào `.git/config`, kèm nút mở ngay repo vừa clone); bấm **Tải ZIP** tải tệp `<repo>-<nhánh>.zip` trực tiếp qua trình duyệt.

- Cập nhật mục Languages trong cột About của trang chi tiết repo GitHub tự đổi theo nhánh đang chọn với bộ từ điển đầy đủ chính thức từ GitHub Linguist (`backend/src/GitHub/github-languages.json`: 604 ngôn ngữ `programming`/`markup`, 1.100 phần mở rộng, 28 phần mở rộng kép, 183 tên tệp và 726 màu chính thức). Lấy trực tiếp commit SHA đầu nhánh từ `/branches` để không hỏng với nhánh chứa `/` hoặc Unicode (như `UX/UI-(-trí)`, `GIT-GUI-(-zig)`) hay khi duyệt thư mục con, bỏ qua `vendor/`/`node_modules/`/`dist/`/`.min.*` và tệp văn bản/dữ liệu.

- Bỏ nút Chép URL và Mở trên GitHub khỏi từng thẻ danh sách repository GitHub (bấm trực tiếp thẻ để mở trang chi tiết repo).

- Thêm trang chi tiết repository kiểu GitHub ngay trong tab GitHub khi bấm vào một repo (`backend/src/GitHub/ReadGitHubRepository.php`, `GET /api/github/repo`, `GET /api/github/file`): tiêu đề repo với Watch/Fork/Star, chọn nhánh, bộ lọc Go to file, nút `<> Code` chép URL HTTPS, thanh commit mới nhất, duyệt thư mục/breadcrumb, xem mã nguồn tô cú pháp Dracula, xem trước README, cùng cột phải About, Contributors và thanh tỷ lệ Languages.

- Thay vùng chính bên phải khi mở tab GitHub (ẩn `Code & Blame | So sánh | Khôi phục`) bằng danh sách các repository GitHub mà tài khoản đã tạo (`GET /api/github/repos`, `backend/src/GitHub/ListGitHubRepositories.php`, `#view-github` trong `workspace.php`, hỗ trợ tìm kiếm, lọc Public/Private, chép URL HTTPS và mở trên GitHub).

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

Kiểm tra trang chi tiết issue/bình luận với GitHub thật và WebView; kiểm tra quyền của tài khoản owner và cộng tác viên trên repo đích.

Thử chạy gói desktop và kiểm tra WebView, Git và hộp thoại chọn thư mục trong phiên đồ họa Linux. Phiên kiểm thử hiện tại không khởi tạo được GTK. Smoke test HTTP vẫn cần môi trường cho phép mở cổng localhost.

## Môi trường desktop NixOS

Đã bổ sung Rust/Cargo, pkg-config, GTK, WebKitGTK, glib-networking và hook môi trường đồ họa vào flake. Lock dùng revision NixOS 26.11 có sẵn trong cấu hình hệ thống. Kiểm tra cú pháp Nix qua, nhưng nix develop bị chặn truy cập Nix daemon trong phiên agent nên chưa xác nhận build bằng flake mới.

Đóng gói thêm Git dự phòng cùng helpers và templates. GitLocator ưu tiên Git trong PATH trước khi chọn Git đi kèm. Thêm kiểm thử hai trường hợp và giữ hành vi đường dẫn Git cấu hình rõ ràng.

Explorer dùng SVG tệp/ngôn ngữ và thư mục từ vscode-icons 13.0.0 có sẵn trong extension VS Code trên máy. Lưu nguồn và giấy phép cạnh tài nguyên. Kiểm tra ánh xạ tên tệp, đuôi tệp, icon mặc định và 40 test PHPUnit đều qua. Chưa kiểm tra giao diện thật và chưa build lại gói desktop cho thay đổi icon.

Thêm Highlight.js 11.0.1 chạy offline và CSS bảng màu Dracula cho Code và hai cột diff. Tô toàn văn bản trước khi chia dòng để giữ comment nhiều dòng. Đã kiểm tra HTML được escape, span cân bằng, cú pháp và 40 test PHPUnit. Ngôn ngữ chưa có grammar dùng văn bản thường, diff có thể thiếu ngữ cảnh ngoài patch. Chưa thử giao diện thật hoặc build lại gói desktop cho thay đổi này.

Đã build lại gói release Linux x86_64 chứa icon vscode-icons và tô cú pháp Dracula. Kiểm tra danh sách archive xác nhận có icon, Highlight.js, CSS Dracula, Git và Zenity. Chưa chạy WebView trên phiên đồ họa thật.

Sửa lỗi History gọi filter_var không tồn tại do PHP desktop dùng -n. Gói mới kèm filter.so khi PHP chưa tích hợp filter, tạo php.ini riêng và đặt extension_dir theo vị trí runtime để chạy sau giải nén. Đã kiểm tra query limit bằng PHP tối giản có filter và 40 test PHPUnit qua.
