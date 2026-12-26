# Báo cáo giai đoạn 3 — Tích hợp và sắp xếp frontend Git GUI

**Người thực hiện** — Linh  
**Ngày thực hiện** — 24/12/2026

## Công việc đã làm

- Đưa giao diện từ bản UX/UI của Trí vào frontend chính. Giao diện gọi lại các API Git của backend hiện tại.
- Tách CSS vào `frontend/public/style.css`. Rút `index.php` từ 274 xuống 38 dòng bằng cách đưa thanh mở repo, vùng làm việc, thanh trạng thái và các hộp thoại vào `frontend/views/`.
- Sắp xếp JavaScript theo thao tác của người dùng. `app.js` giữ phần khởi động, điều hướng và hàm gọi API dùng chung.
- Nối thao tác bấm một commit với API diff theo commit, gửi hash đầy đủ. Giữ luồng mở trình chọn thư mục trên web khi API hộp thoại hệ điều hành trả mã `501`.
- Cập nhật sơ đồ thư mục và nhật ký tiến độ. [Sơ đồ thư mục](../file-structure.md) · [Tiến độ](../PROGRESS.md)

## Vị trí mã frontend

| Thư mục | Chức năng |
|---|---|
| `frontend/public/repository/` | Chọn thư mục, mở hoặc khởi tạo repo, cấu hình danh tính Git |
| `frontend/public/changes/` | Xem trạng thái tệp, stage và tạo commit |
| `frontend/public/history/` | Xem lịch sử commit và so sánh thay đổi |
| `frontend/public/files/` | Duyệt tệp, xem mã nguồn, blame và khôi phục |
| `frontend/views/` | HTML của các vùng giao diện được ghép từ `index.php` |

## Kết quả kiểm thử

- PHPUnit qua 37 test và 260 assertion. Kiểm tra cú pháp PHP và JavaScript đều qua.
- HTML do PHP xuất ra trước và sau khi tách các vùng giao diện giống hệt nhau.
- Kiểm tra giả lập bằng Node.js xác nhận thứ tự tải script, yêu cầu diff dùng hash đầy đủ và luồng chuyển sang trình chọn trên web khi API trả `501`.
- Chưa kiểm tra trên trình duyệt thật hoặc hộp thoại hệ điều hành vì môi trường kiểm thử không mở được cổng localhost.
