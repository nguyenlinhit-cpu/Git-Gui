# Báo cáo giai đoạn 3 — Sắp xếp backend Git GUI

**Người thực hiện:** Linh  
**Ngày kiểm tra:** 23/12/2026

## Công việc đã làm

- Tách mã truy cập thư mục trên máy vào `Machine/Directories` và hộp thoại chọn thư mục của hệ điều hành vào `Machine/FolderPicker`.
- Gom các thao tác Git theo tính năng. `History` đọc lịch sử commit, `Blame` đọc thông tin từng dòng, `Diff` so sánh thay đổi, `WorkingTree` xem trạng thái và stage, `RepositoryFiles` duyệt và khôi phục tệp. Khởi tạo repo, danh tính và tạo commit có thư mục riêng.
- Đặt các kiểu kết quả cạnh tính năng sử dụng chúng. Đổi tên các class thao tác để dễ tìm theo công việc, ví dụ `StageChanges` và `CreateCommit`.
- Cập nhật namespace và điểm gọi trong router, controller và bộ test. Lỗi thư mục dùng `DirectoryException`, và router vẫn trả các trường lỗi mà frontend đang đọc.
- Cập nhật hướng dẫn tra mã theo API, sơ đồ thư mục và tiến độ. [Hướng dẫn](../huongdan.md) · [Sơ đồ thư mục](../file-structure.md) · [Tiến độ](../PROGRESS.md)

## Kết quả kiểm thử

| Kiểm tra | Kết quả |
|---|---|
| PHPUnit 11.5.58 trên PHP 8.3.22 | Qua 36 test và 252 assertion. |
| Cú pháp PHP và autoload PSR-4 | Toàn bộ tệp PHP trong backend qua kiểm tra cú pháp. Composer tạo autoload ở chế độ nghiêm ngặt thành công. |
| Router qua PHP CLI với repo tạm | Qua 5 tình huống gồm kiểm tra repo, duyệt thư mục, từ chối đường dẫn không tồn tại, xem lịch sử và xem tác giả từng dòng. |
| Smoke test qua HTTP | Chưa xác minh. PHP không mở được cổng loopback, các yêu cầu trả mã curl `000` và script ghi 0 ca qua, 39 ca thất bại. |
| Hộp thoại chọn thư mục | Chưa thử trên giao diện hệ điều hành. |
