# Báo cáo giai đoạn 4 — Frontend Git GUI

**Người thực hiện** — Trí

## Tích hợp và sắp xếp giao diện

- Đưa bản UX/UI vào frontend chính, nối các thao tác với API backend hiện tại.
- Tách CSS khỏi `index.php`. JavaScript được chia vào `repository/`, `changes/`, `history/` và `files/` theo thao tác người dùng.
- Tách HTML thành thanh mở repo, vùng làm việc, thanh trạng thái và hộp thoại trong `frontend/views/`. `index.php` còn 38 dòng để ghép giao diện trước khi bổ sung script và stylesheet mới. Kiểm tra tại thời điểm tách xác nhận HTML đầu ra giống hệt.

## Xem mã và blame

- Bỏ nút **Blame theo dòng**, hai ô nhập khoảng dòng, nút **Tải** và hai nút phụ **Khôi phục tệp**, **Chép đường dẫn** trong vùng xem mã.
- Khi rê chuột hoặc bấm vào dòng mã, giao diện hiển thị tác giả, mã ngắn và tiêu đề commit cạnh dòng đó. Dòng chưa được commit được ghi rõ. Dữ liệu blame được tải một lần khi bắt đầu tương tác với tệp đang mở.

## So sánh commit

- Tab **So sánh** mở sẵn hai ô **Commit A** và **Commit B**. Danh sách xổ xuống hiển thị mã ngắn và tiêu đề commit, có mục **Nhập mã khác…** cho commit ngoài danh sách. Giao diện tự tải kết quả khi chọn đủ hai mốc.
- Chia kết quả thành từng khung tệp có thể thu gọn. Mỗi khung có tên tệp, số dòng thêm và xóa, cùng hai cột **Trước** và **Sau** có số dòng. Tệp mới để trống cột trước. Tệp nhị phân hiển thị thông báo thay đổi.
- Thay ô nhập đường dẫn bằng **Chỉ tệp đang chọn**. Bật ô tích để xem riêng tệp đang chọn. Bỏ tích để xem kết quả của toàn bộ tệp.

## Xem thay đổi từ Lịch sử

- Bấm một commit trong **Lịch sử** sẽ mở toàn bộ thay đổi của commit đó. Ô **Chỉ tệp đang chọn** được ẩn ở chế độ xem một commit và xuất hiện lại khi chuyển sang so sánh A → B.
- Bỏ các nút **Xem diff**, **Đặt làm A**, **Đặt làm B** và **Khôi phục repo** khỏi vùng kết quả. Khi đổi commit, giao diện tự tải lại diff. Người dùng chọn A/B trong tab **So sánh** và thực hiện khôi phục trong tab **Khôi phục**.

## Khôi phục nhiều tệp

- Thêm phạm vi **Nhiều tệp** và cây tệp, thư mục có ô tích. Tích thư mục chọn toàn bộ tệp bên trong, kể cả thư mục con. Tích một tệp chỉ chọn tệp đó.
- Ô chọn có hai trạng thái. Nếu bỏ tích một tệp sau khi đã chọn thư mục, ô thư mục cha cũng bỏ tích và các tệp khác vẫn được chọn.
- Hộp xác nhận liệt kê đúng những tệp còn được tích trước khi gửi yêu cầu khôi phục.

## Kiểm thử

Đã kiểm tra cú pháp JavaScript và PHP của giao diện. Kiểm tra giả lập xác nhận luồng rê chuột hoặc bấm để xem blame, tự tải diff khi chọn commit, hiển thị diff theo tệp, ẩn bộ lọc khi xem một commit và lập danh sách khôi phục từ cây thư mục. Bộ PHPUnit toàn dự án gần nhất đạt **40 test và 281 assertion**.

## Icon, tô cú pháp và chế độ tối

- Thay nhãn chữ viết tắt trong Explorer bằng SVG ngôn ngữ, tệp và thư mục từ vscode-icons 13.0.0. Tài nguyên lấy từ extension có sẵn trên máy do tải GitHub bị lỗi DNS. Lưu nguồn và giấy phép trong thư mục tài nguyên, hỗ trợ dùng offline.
- Thêm Highlight.js 11.0.1 cùng bảng màu Dracula vào Code và hai cột diff. Tô toàn văn bản trước khi chia dòng để giữ trạng thái comment nhiều dòng. Ngôn ngữ chưa có grammar hiển thị văn bản thường.
- Kiểm tra ánh xạ icon theo tên/đuôi tệp, icon mặc định, HTML được escape và span tô màu cân bằng. Patch diff chỉ chứa một phần tệp, nên màu có thể thiếu ngữ cảnh ngoài các đoạn được trả về.
- Sửa ô chọn nền trắng trong chế độ tối bằng `color-scheme` theo theme, nền và chữ theo biến CSS, cùng mũi tên select tùy chỉnh.

Người dùng đã cung cấp ảnh giao diện desktop để báo lỗi History và ô chọn nền trắng. Agent chưa kiểm tra trực quan bản sửa cuối trong WebView thật. Các tài nguyên mới và CSS đã được đưa vào gói release.
