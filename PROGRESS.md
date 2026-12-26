# Tiến độ Git GUI

## Đã xong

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
