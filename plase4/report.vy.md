# Báo cáo giai đoạn 4 — Backend Git GUI

**Người thực hiện** — Vỹ

## Khôi phục nhiều tệp

- Mở rộng `POST /api/restore` với phạm vi `files`. Yêu cầu gửi thư mục gốc repo, hash đầy đủ của commit đích và mảng `files` chứa đường dẫn tương đối của các tệp đã chọn. Hai phạm vi hiện có là `file` và `repo`.
- Bổ sung `GET /api/explorer?tracked=1` để frontend lấy danh sách tệp Git đang theo dõi và dựng cây tích chọn. Khi người dùng tích một thư mục, frontend gửi danh sách tệp bên trong thư mục đó.
- Kiểm tra thư mục gốc repo, commit đích và toàn bộ danh sách trước khi thực thi. Từ chối yêu cầu nếu danh sách rỗng, có đường dẫn Git chưa theo dõi, có thay đổi chưa commit ở tệp đã chọn hoặc tệp không tồn tại trong commit đích.
- Loại đường dẫn lặp và chạy một lệnh Git cho cả nhóm. Danh sách đường dẫn được truyền qua tệp tạm để hỗ trợ tên có ký tự đặc biệt và tránh giới hạn độ dài dòng lệnh. Git cập nhật thư mục làm việc và vùng stage, còn HEAD giữ nguyên.

Mã chính nằm trong [RestoreRepositoryFiles.php](../backend/src/Git/RepositoryFiles/RestoreRepositoryFiles.php) và [ApiController.php](../backend/src/Http/ApiController.php).

## API phục vụ blame và so sánh

Frontend dùng lại `/api/blame` để lấy tác giả và commit theo dòng. `/api/diff` tiếp tục cung cấp patch, thông tin từng tệp và vị trí các đoạn thay đổi.

- Khi người dùng bấm một commit trong **Lịch sử**, frontend gọi `GET /api/diff` với `mode=commit` và hash đầy đủ trong `to`. Yêu cầu không gửi bộ lọc `path`, nên kết quả gồm toàn bộ tệp thay đổi trong commit.
- Khi so sánh A → B, frontend gửi `mode=commits`, `from` và `to`. Nếu bật **Chỉ tệp đang chọn**, frontend gửi thêm `path` để giới hạn kết quả.
- Việc bỏ nút **Xem diff**, các nút đặt commit làm A/B và nút khôi phục nhanh chỉ thay đổi cách gọi từ giao diện. Tab **Khôi phục** vẫn sử dụng API hiện có.

## Kiểm thử

Bộ PHPUnit đạt **38 test và 276 assertion**. Ca mới kiểm tra khôi phục thành công nhiều tệp, xử lý đường dẫn lặp và tên chứa dấu ngoặc vuông, giữ nguyên thay đổi ở tệp ngoài phạm vi, đồng thời xác nhận một đường dẫn không hợp lệ sẽ chặn cả nhóm trước khi ghi. [GitCommandsTest.php](../backend/tests/GitCommandsTest.php)
