# Tiến độ Git GUI

## Đã xong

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

Chạy smoke test HTTP và kiểm tra giao diện trên trình duyệt trong môi trường cho phép PHP mở cổng localhost. Kiểm tra Nix dev shell ở nơi truy cập được Nix daemon và thử hộp thoại chọn thư mục từ terminal trong phiên đồ họa.
