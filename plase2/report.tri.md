# Báo cáo công việc UX/UI — Dự án Git GUI

- **Sinh viên thực hiện:** Nguyễn Quang Trí
- **Nhánh làm việc:** `UX/UI-(-trí)`
- **Phạm vi phụ trách:** Thiết kế và hoàn thiện giao diện web (`frontend/public/index.html`) theo phong cách GitHub Desktop, tương thích với backend PHP (`backend/router.php`) và logic phía client (`frontend/public/app.js`).

---

## Chi tiết từng công đoạn thực hiện

### Công đoạn 1: Phân tích cấu trúc dự án và chọn cách tổ chức HTML/CSS
- Kiểm tra cách dự án phục vụ tài nguyên tĩnh qua PHP server và `backend/router.php`.
- Gộp CSS trực tiếp vào `frontend/public/index.html` thay vì tách file riêng, giúp giao diện tải ổn định, tránh lỗi đường dẫn/router và giữ cấu trúc file gọn gàng khi làm việc nhóm.

### Công đoạn 2: Xây dựng bố cục và xử lý lỗi hiển thị ban đầu
- Sắp xếp giao diện theo các khu vực rõ ràng: thanh chọn/kiểm tra thư mục repo trên cùng, thông tin Repository & Danh tính Git, cột thao tác bên trái và khu vực Diff / Blame bên phải.
- Sửa lỗi tràn viền của nút lưu cấu hình danh tính Git và căn chỉnh bố cục responsive khi thu nhỏ màn hình.

### Công đoạn 3: Nâng cấp màu sắc chuẩn GitHub Primer và chia tab thao tác
- Áp dụng bảng màu GitHub Dark (`#010409`, `#0d1117`, `#161b22`, `#30363d`) làm mặc định, thêm nút chuyển đổi nhanh sang giao diện sáng (**Light**) và nút ẩn/hiện nhanh khu vực **Cấu hình Repo**.
- Chia cột trái thành 2 tab **Changes** và **History** để chuyển đổi giữa stage/commit và xem lịch sử commit thuận tiện hơn.
- Đồng bộ màu hiển thị của **Diff** và **Blame** để dễ nhìn trên nền tối mà vẫn giữ nguyên logic của `app.js`.

### Công đoạn 4: Kiểm thử cục bộ trên máy (Local Test)
- Khởi chạy PHP server trên máy (`http://127.0.0.1:8080`) trỏ đúng `frontend/public` và `backend/router.php`.
- Kiểm tra các luồng kiểm tra repo, đổi tab **Changes / History**, chuyển theme **Light / Dark**, xem **Diff** và xem **Blame**, xác nhận dữ liệu được đọc động từ máy/repo hiện tại và không báo lỗi.

### Công đoạn 5: Commit, Push lên nhánh `UX/UI-(-trí)` và chuẩn bị Pull Request
- Commit các cập nhật giao diện và đẩy lên nhánh `UX/UI-(-trí)` qua GitHub Desktop.
- Tạo file `report.tri.md` để ghi lại từng công đoạn phục vụ giải trình khi giảng viên hỏi và chuẩn bị mở Pull Request để gộp nhánh sau khi kiểm thử.