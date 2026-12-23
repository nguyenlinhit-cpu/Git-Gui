# Báo cáo giai đoạn 4 — Frontend Git GUI

**Người thực hiện** — Trí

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

Đã kiểm tra cú pháp JavaScript và PHP của giao diện. Kiểm tra giả lập xác nhận luồng rê chuột hoặc bấm để xem blame, tự tải diff khi chọn commit, hiển thị diff theo tệp, ẩn bộ lọc khi xem một commit và lập danh sách khôi phục từ cây thư mục. Bộ PHPUnit của dự án đạt **38 test và 276 assertion**. Giao diện chưa được kiểm tra trên trình duyệt thật.
