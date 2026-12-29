# Lời dẫn thuyết trình Git GUI

15 slide · Tổng thời gian gợi ý: 19 phút 35 giây (đã gồm thời gian chỉ ảnh / thao tác; chưa gồm hỏi đáp).

Điền tên người trình bày ở slide 1. Mở PowerPoint ở Presenter View để đọc Notes; các lời dẫn bên dưới cũng đã nhúng vào từng slide. Tập một lượt và điều chỉnh nhịp nói. Nếu demo trực tiếp, dùng repo thử nghiệm; không gửi tệp, tạo issue hoặc thay đổi quyền trên repo thật chỉ để minh họa. Có thể dùng ảnh trong slide làm phương án dự phòng.

Các ảnh được lấy từ file local của các phiên làm việc trước. Slide 6–7 dùng API giả lập. Slide 9 chỉ thể hiện trạng thái đang gửi. Slide 10–11 là ảnh Analysis trước đây, không phải số liệu lần quét hiện tại. Nội dung kỹ thuật dựa trên README.md, PROGRESS.md và mã nguồn tại thời điểm soạn. Không chạy lại test ứng dụng khi làm bộ slide.

## Slide 1 — Giới thiệu (45 giây)

Em xin trình bày dự án Git GUI, một công cụ hỗ trợ thao tác Git và GitHub thông qua giao diện trực quan. Ngoài quản lý phiên bản, dự án còn có Codebase Constellation, tức sơ đồ giúp quan sát cấu trúc và liên kết giữa các tệp mã nguồn. Trong bài trình bày, em sẽ đi từ vấn đề người dùng gặp phải, giới thiệu cách thiết kế hệ thống, sau đó minh họa các chức năng chính và kết thúc bằng kết quả kiểm thử cùng hướng phát triển. Các ảnh demo được lấy từ những phiên làm việc trước của dự án; ảnh dùng dữ liệu kiểm thử sẽ có chú thích riêng.

**Nguồn:** README.md; PROGRESS.md; mã nguồn dự án.

## Slide 2 — Vấn đề (65 giây)

Khi làm việc với Git, người mới thường hiểu mục tiêu nhưng chưa nhớ chính xác câu lệnh cần dùng. Chẳng hạn, trước khi commit cần biết tệp nào đã thay đổi, tệp nào đã đưa vào stage và nội dung khác biệt là gì. Đồng thời, các công việc liên quan GitHub như xem repository, issue hay lịch sử lại thường nằm ở một cửa sổ khác. Với dự án lớn, vấn đề còn nằm ở việc đọc hiểu: nhìn cây thư mục chưa đủ để biết chức năng này đi qua những tệp nào. Ba nhu cầu đó tạo động lực xây dựng ứng dụng: giúp người dùng thực hiện thao tác, theo dõi thay đổi và tìm hiểu mối liên hệ trong mã nguồn trên một giao diện. Đây là định hướng thiết kế, chưa phải kết quả khảo sát hay số liệu đo mức tiết kiệm thời gian.

**Nguồn:** README.md; PROGRESS.md; mã nguồn dự án.

## Slide 3 — Mục tiêu và phạm vi (60 giây)

Phạm vi của dự án được chia thành ba nhóm. Nhóm thứ nhất làm việc với repository trên máy, bao gồm các thao tác Git thường dùng và xem thay đổi. Nhóm thứ hai kết nối với GitHub để xử lý những công việc liên quan repository từ xa, issue và cộng tác. Nhóm thứ ba phân tích mã nguồn rồi biểu diễn bằng đồ thị. Điểm chung của ba nhóm là giữ thông tin trong luồng làm việc hiện tại, giúp người dùng hiểu trước khi quyết định. Cần phân biệt rõ rằng thao tác Git local tác động repository trên máy, còn các chức năng GitHub phụ thuộc tài khoản và quyền truy cập từ xa. Phần Analysis hỗ trợ tìm hiểu quan hệ được nhận diện từ mã nguồn; nó không thay thế hoàn toàn việc đọc code hoặc kiểm thử chương trình.

**Nguồn:** README.md; PROGRESS.md; mã nguồn dự án.

## Slide 4 — Kiến trúc và công nghệ (90 giây)

Về kiến trúc, giao diện dùng HTML, CSS và JavaScript. Sơ đồ phân tích được vẽ trên Canvas để có thể tương tác với nhiều nút và cạnh. Giao diện gửi yêu cầu đến API PHP; backend kiểm tra dữ liệu đầu vào rồi chuyển cho các thành phần nghiệp vụ tương ứng. Những thao tác phiên bản được thực hiện thông qua Git CLI. Phần GitHub dùng API và GitHub CLI tùy luồng đăng nhập hoặc tác vụ. Bộ phân tích mã nguồn là một nhóm dịch vụ riêng. Ở chế độ desktop Linux, Tauri cung cấp cửa sổ WebView và quản lý vòng đời tiến trình PHP chạy trên địa chỉ loopback. Như vậy vỏ desktop sử dụng lại phần lớn giao diện và backend của web local. Docker hỗ trợ môi trường chạy, còn Nix hỗ trợ môi trường phát triển và đóng gói. Bài này tập trung vào kiến trúc hiện có; không khẳng định mọi nền tảng desktop đều đã được kiểm thử tương đương.

**Điểm chỉ / thao tác:** Chỉ lần lượt từ giao diện xuống API, rồi tới Git/GitHub; chỉ khối Tauri bên phải.

**Nguồn:** composer.json; backend/router.php; src-tauri; desktop; README.md.

## Slide 5 — Quy trình Git local (75 giây)

Một quy trình cơ bản bắt đầu từ việc mở thư mục repository. Giao diện hiển thị cây tệp và trạng thái thay đổi để người dùng biết mình đang làm việc ở đâu. Tiếp theo cần đọc diff, vì tên tệp thay đổi chưa nói lên nội dung thực sự đã sửa. Sau khi kiểm tra, người dùng chọn đưa tệp vào stage rồi nhập nội dung commit. Dự án yêu cầu có danh tính Git, có tệp đã stage và có thông điệp trước khi cho commit. Sau khi tạo commit, người dùng có thể quay lại lịch sử, mở diff hoặc xem blame để biết nguồn gốc của một dòng mã. Khi cần khôi phục nhiều tệp, hệ thống có bước xác nhận và kiểm tra điều kiện thay vì lập tức ghi đè. Luồng này minh họa mục tiêu chính: biến một chuỗi thao tác Git thành các bước có trạng thái nhìn thấy được.

**Điểm chỉ / thao tác:** Nếu demo trực tiếp: dùng repo thử nghiệm, sửa một dòng rồi lần lượt mở diff, stage và commit. Không dùng repo có thay đổi quan trọng.

**Nguồn:** README.md; PROGRESS.md; mã nguồn dự án.

## Slide 6 — Demo diff và chi tiết commit (90 giây)

Ở ảnh này, giao diện mở trang chi tiết của một commit trong ứng dụng. Bên trái là danh sách tệp thay đổi, còn bên phải là phần so sánh trước và sau. Màu xanh biểu diễn nội dung thêm và màu đỏ biểu diễn nội dung bị xóa. Người dùng có thể lọc đường dẫn, tìm trong những patch đã tải và chuyển kiểu hiển thị khi cần. Khi một diff quá lớn, ứng dụng có thể thu gọn để tránh tải nặng ngay lúc mở trang. Với tệp nhị phân hoặc tệp không có patch, giao diện cần nêu rõ giới hạn. Đây là ảnh từ môi trường kiểm thử API giả lập, nên các mã commit và dữ liệu hiển thị dùng để kiểm tra hành vi giao diện. Điểm cần nhấn mạnh là người dùng đọc được nội dung thay đổi trong cùng ứng dụng trước khi tiếp tục công việc.

**Điểm chỉ / thao tác:** Chỉ một tệp ở cây bên trái, vùng trước/sau và ô tìm kiếm. Nếu trình chiếu bằng ảnh, dành khoảng 20 giây mô tả một dòng thêm và một dòng xóa.

**Nguồn:** frontend/public/github/history; README.md; /tmp/git-gui-commit-detail-desktop.png.

## Slide 7 — Demo lịch sử GitHub (75 giây)

Phần lịch sử GitHub cho phép xem các commit của repository từ xa mà không phải chuyển sang trang web GitHub. Người dùng chọn nhánh, tác giả hoặc khoảng thời gian để thu hẹp danh sách. Các commit được nhóm theo ngày để dễ theo dõi diễn biến. Khi chọn một commit, ứng dụng mở màn hình chi tiết như slide trước. Những thông tin như chữ ký Verified hoặc checks được lấy theo dữ liệu GitHub và quyền mà phiên đăng nhập được cấp. Không nên hiểu mọi trạng thái checks đều luôn có sẵn, vì API có thể giới hạn quyền hoặc trả dữ liệu chưa đầy đủ. Ảnh này cũng dùng API giả lập để kiểm tra giao diện và phân trang. Luồng quan trọng là từ danh sách lịch sử đến nội dung thay đổi, sau đó quay lại repository mà vẫn giữ được bối cảnh.

**Điểm chỉ / thao tác:** Chỉ bộ lọc nhánh, All users / All time và nút mở commit.

**Nguồn:** README.md; backend/src/GitHub/History; /tmp/git-gui-commits-desktop.png.

## Slide 8 — Chức năng cộng tác (70 giây)

Bên cạnh lịch sử, nhóm chức năng GitHub còn hỗ trợ quản lý repository và công việc nhóm. Người dùng có thể tạo hoặc tìm repository, xem tài liệu, duyệt tệp và quản lý nhánh theo quyền được cấp. Phần issue hỗ trợ nội dung Markdown, bình luận và thay đổi trạng thái. Một số metadata như label, assignee hoặc type phụ thuộc khả năng của repository và quyền thực tế. Với repository của tài khoản khác, luồng fork giúp tạo bản sao trong phạm vi GitHub cho phép. Quản lý cộng tác viên cần quyền quản trị phù hợp và lời mời chỉ có hiệu lực sau khi người nhận chấp nhận. Những nút giao diện hỗ trợ hướng dẫn người dùng, nhưng backend vẫn phải kiểm tra quyền. Việc trình bày các chức năng này cho thấy phạm vi đã có trong mã nguồn; những luồng chưa xác nhận với GitHub thật sẽ được nêu ở phần giới hạn.

**Nguồn:** README.md; PROGRESS.md; mã nguồn dự án.

## Slide 9 — Demo Push theo tệp (100 giây)

Luồng Push trong dự án có một điểm cần giải thích rõ: ứng dụng có thể tạo commit riêng trên nhánh đích từ những tệp người dùng chọn, thay vì đẩy nguyên lịch sử nhánh local. Người dùng chọn repository và nhánh đích, tải bản xem trước, chọn tệp rồi kiểm tra thông điệp. Những tệp không chọn trên nhánh đích được giữ nguyên. Commit, index và nội dung chưa commit trên máy được giữ theo thiết kế của luồng này. Backend đối chiếu trạng thái nhánh đích với bản xem trước; nếu nhánh đã thay đổi, người dùng cần tải lại để xác nhận. Việc tạo một commit riêng cũng có nghĩa lịch sử remote có thể khác lịch sử local sau thao tác. Ảnh đang ở trạng thái xử lý 13 tệp, nên chỉ minh họa tiến trình và thông tin lựa chọn, không chứng minh thao tác đã thành công. Khi demo thật cần dùng repository thử nghiệm và xác nhận kết quả trả về.

**Điểm chỉ / thao tác:** Chỉ nhánh đích, nội dung commit, danh sách tệp và thanh trạng thái. Dành 15 giây giải thích khác biệt của luồng này so với git push thông thường.

**Nguồn:** README.md; backend/src/GitHub/Push; ảnh desktop /tmp/codex-clipboard-K0kdDP.png.

## Slide 10 — Demo sơ đồ mã nguồn (100 giây)

Đây là nhóm chức năng tạo điểm khác biệt cho dự án. Khi quét một thư mục, ứng dụng dựng cây cấu trúc và đồ thị các tệp, API hoặc bảng dữ liệu được nhận diện. Các cụm giúp nhìn thấy những phần của dự án, còn đường nối cho biết quan hệ mà bộ phân tích tìm được. Người dùng có thể zoom, kéo bản đồ, tìm tên tệp hoặc sử dụng minimap để định vị. Trong ảnh có 859 tệp và 1.801 liên kết; đây là số đếm của một lần quét trước, phụ thuộc phạm vi quét và những thư mục được tính vào. Đặc biệt ảnh có cả thư mục bản đóng gói, nên không dùng con số này để kết luận quy mô mã nguồn duy nhất. Tình huống sử dụng là khi mới tiếp cận dự án: thay vì mở từng tệp, người dùng nhìn bản đồ để chọn khu vực cần đọc trước, rồi mở một nút để đi sâu.

**Điểm chỉ / thao tác:** Chỉ cây thư mục, vùng cụm phía giữa, tệp được chọn và minimap. Nếu demo trực tiếp: tìm một tệp nhỏ, zoom vừa đủ và mở Inspector.

**Nguồn:** backend/src/CodebaseAnalysis; frontend/public/analysis; ảnh /tmp/codex-clipboard-PIBZNm.png.

## Slide 11 — Demo Inspector (95 giây)

Khi chọn một nút, bảng Inspector hiển thị đường dẫn, loại tệp, mã nguồn và các tham chiếu. Trong ví dụ này, tệp issue-detail.js có các liên kết đến những tệp giao diện khác và một endpoint backend được phát hiện. Người dùng có thể bắt đầu từ một chức năng như mở chi tiết issue, sau đó xem tệp liên quan để tìm đường đi của dữ liệu. Số dòng ở phần tham chiếu giúp định vị nhanh hơn so với việc tự tìm chuỗi trong toàn dự án. Trên đồ thị, những đường nối được nhấn mạnh giúp liên hệ phần code với cấu trúc tổng thể. Tuy vậy, đây vẫn là kết quả phân tích tĩnh dựa trên những quy tắc hỗ trợ. Mã được tạo động, đường dẫn tính lúc chạy hoặc lời gọi gián tiếp có thể chưa được nhận diện đầy đủ. Vì thế Inspector là công cụ gợi ý và điều hướng cho người đọc, không phải bằng chứng rằng mọi phụ thuộc đều đã được tìm thấy.

**Điểm chỉ / thao tác:** Chỉ tệp issue-detail.js, vùng mã, dòng API và cạnh nối tới markdown.js. Dành 20 giây mô tả một bước lần từ frontend sang API.

**Nguồn:** frontend/public/analysis/render_inspector_ui.js; render_code_viewer_ui.js; ảnh /tmp/codex-clipboard-Ot6GEG.png.

## Slide 12 — Quy trình phân tích (85 giây)

Bộ phân tích đi qua bốn bước chính. Đầu tiên là lấy danh sách tệp rồi chuẩn hóa đường dẫn và loại những mục thuộc danh sách bỏ qua. Tiếp theo, các dịch vụ tìm những mẫu tham chiếu mà hệ thống hỗ trợ: import, include, liên kết JavaScript, endpoint API, định nghĩa bảng và truy vấn SQL. Sau đó các tham chiếu được đối chiếu với các nút trong dự án để hình thành cạnh và cụm thư mục. Cuối cùng backend trả dữ liệu đồ thị cho phần hiển thị Canvas. Explorer và Inspector sử dụng cùng bối cảnh đó để điều hướng giữa danh sách, bản đồ và mã nguồn. Dự án cũng có phần xuất HTML để chia sẻ bản phân tích. Việc nhận diện bảng SQL ở đây là phân tích nội dung schema hoặc truy vấn trong mã, không có nghĩa ứng dụng tự kết nối và đọc cơ sở dữ liệu đang chạy. Cách tách thành các bước giúp sửa quy tắc nhận diện mà không phải viết lại phần vẽ.

**Điểm chỉ / thao tác:** Liên hệ từng bước với dữ liệu vào là mã nguồn và đầu ra là graph.

**Nguồn:** AnalyzeCodebaseService.php; ExtractReferencesService.php; ParseSqlSchemaService.php; GraphBuilder.php; BuildWebExportService.php.

## Slide 13 — An toàn và xử lý lỗi (75 giây)

Vì ứng dụng có khả năng chạy Git và thay đổi tệp, an toàn không thể chỉ dựa vào việc ẩn nút trên giao diện. API kiểm tra Host và Origin để giới hạn yêu cầu phù hợp với môi trường local. Đường dẫn phải nằm trong phạm vi được cho phép, còn chế độ desktop sử dụng mã phiên cho các yêu cầu. Những thao tác nhạy cảm như khôi phục cần kiểm tra điều kiện và xác nhận. Các thay đổi trên GitHub vẫn phụ thuộc quyền của tài khoản và chính sách của repository. Với tác vụ ghi đồng thời, backend có cơ chế khóa để tránh nhiều yêu cầu sửa dữ liệu chồng lên nhau. Riêng luồng gửi tệp cần đối chiếu nhánh đích với bản xem trước để tránh dùng trạng thái cũ. Đây là các lớp kiểm soát đang có trong thiết kế, không phải tuyên bố hệ thống đã được kiểm toán bảo mật toàn diện.

**Điểm chỉ / thao tác:** Nêu ví dụ: hai thao tác ghi cùng lúc hoặc nhánh đích có commit mới sau khi tải preview.

**Nguồn:** RequestGuard.php; Request.php; desktop/router.php; README.md; PROGRESS.md.

## Slide 14 — Kiểm thử và giới hạn (95 giây)

Nhật ký dự án ghi lại nhiều lớp kiểm tra: PHPUnit cho backend, các bài hồi quy JavaScript, build đóng gói và các tình huống thao tác native hoặc WebView. Ví dụ, những thay đổi gần đây đã có bài kiểm tra về cuộn Inspector, tương tác chọn nút, khóa ghi và việc phản hồi trong lúc có tác vụ dài. Tuy nhiên, một bài kiểm thử qua chỉ chứng minh tình huống đã chạy trong môi trường đó. Nhật ký vẫn nêu những phần cần xác minh bằng GitHub thật, token có quyền khác nhau và các chính sách tổ chức. Lỗi treo Inspector mà người dùng từng gặp cũng chưa được xác nhận đã hết trên chính phiên thao tác của người dùng. Bản desktop Linux và web local là trọng tâm hiện có; không suy rộng sang Windows khi chưa kiểm tra. Trong lần làm slide này, em dùng kết quả đã ghi trong PROGRESS.md và không chạy lại toàn bộ bộ kiểm thử. Sự phân biệt này giúp đánh giá kết quả dự án chính xác hơn.

**Điểm chỉ / thao tác:** Chọn một ví dụ hồi quy đã có, sau đó nêu một trường hợp cần xác minh tiếp.

**Nguồn:** PROGRESS.md; backend/tests; frontend/tests; desktop/tests.

## Slide 15 — Hướng phát triển và kết thúc (55 giây)

Ở giai đoạn tiếp theo, ưu tiên đầu tiên là xác minh độ ổn định của tương tác Inspector và đồ thị lớn trên môi trường người dùng thực tế. Ưu tiên thứ hai là kiểm thử các luồng GitHub bằng repository thử nghiệm, với các mức quyền và tình huống lỗi khác nhau. Về bảo trì, dự án đã ghi nhận một số controller, module giao diện và thư mục còn lớn; nên tách từng phần theo domain sau khi thống nhất phạm vi và chạy lại kiểm thử. Kết quả cốt lõi của dự án là đưa thao tác phiên bản, thông tin GitHub và việc lần theo liên kết mã nguồn vào cùng một không gian làm việc. Em xin kết thúc phần trình bày và cảm ơn thầy cô cùng các bạn đã theo dõi. Em sẵn sàng trả lời câu hỏi.

**Điểm chỉ / thao tác:** Dừng ở slide này để nhận câu hỏi. Nếu thời gian còn ít, nêu ba ưu tiên rồi kết thúc.

**Nguồn:** PROGRESS.md, phần Đang làm / Tiếp theo và rà soát cấu trúc; README.md.

## Câu hỏi dự kiến

- **Khác gì công cụ Git GUI thông thường?** Trọng tâm là kết hợp Git local, chức năng GitHub và sơ đồ phụ thuộc mã nguồn. Chưa có đánh giá đối chiếu định lượng với sản phẩm khác.
- **Sơ đồ có nhận diện hết lời gọi không?** Không. Các mẫu mã động hoặc gián tiếp có thể chưa được phân tích đầy đủ; cần đọc code và kiểm thử bổ sung.
- **Số tệp trong ảnh có phải số source duy nhất?** Không. Phạm vi quét trong ảnh có cả bản đóng gói và thay đổi giữa các phiên.
- **Push có giống git push không?** Luồng chọn tệp tạo commit riêng trên nhánh đích; có thể làm lịch sử remote khác local. Xem trước trước khi gửi.
- **Ứng dụng đã hoàn thiện chưa?** Đã có chức năng và các lớp kiểm thử ghi trong nhật ký, nhưng còn các mục cần xác minh với GitHub thật và phiên WebView người dùng.
