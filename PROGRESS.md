# Tiến độ backend

## Đã xong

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

Chạy smoke test HTTP đầy đủ trong môi trường cho phép PHP mở cổng localhost. Kiểm tra Nix dev shell ở nơi truy cập được Nix daemon và thử hộp thoại chọn thư mục từ terminal trong phiên đồ họa.
