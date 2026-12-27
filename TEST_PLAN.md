# Kế hoạch kiểm thử (Test Plan) — Git GUI (PHP)

Tài liệu này dùng cho tester để kiểm tra toàn bộ chức năng, trường hợp biên và lỗi trên **Windows** (Windows 10/11).

## 1. Môi trường cần test
- [ ] **Windows (PHP / XAMPP)**: `C:\xampp\php\php.exe -S localhost:8000 -t frontend/public backend/router.php`
- [ ] **Windows (Docker Desktop)**: `docker compose up --build -d` (repo mount tại `/repo`)
- [ ] **Trình duyệt**: Chrome/Edge và Firefox trên Windows.

## 2. Khởi chạy & Kiểm tra Git (`/api/check`)
- [ ] Mở `http://localhost:8000` khi đã cài Git → hiện đúng đường dẫn và phiên bản Git.
- [ ] Mở bằng `http://127.0.0.1:8000` → hoạt động bình thường.
- [ ] Test trường hợp cổng 8000 đã bị chiếm → đổi cổng khác (vd. `8765`) vẫn chạy bình thường.
- [ ] Test trên repo mới chưa có `vendor/` → kiểm tra thông báo hướng dẫn `composer install`.
- [ ] Test đường dẫn mặc định và đường dẫn không tồn tại → báo lỗi rõ ràng, không crash.

## 3. Chọn & Duyệt thư mục (`/api/pick-folder`, `/api/browse`)
- [ ] **Windows (PHP/XAMPP)**: bấm **Chọn thư mục…** → mở được hộp thoại **Explorer gốc** của Windows, chọn thư mục thành công, bấm **Huỷ** không báo lỗi.
- [ ] **Windows (Docker Desktop)**: bấm **Chọn thư mục…** → chuyển sang hộp thoại duyệt thư mục **trên web**, chọn được `/repo` và thư mục con.
- [ ] Nhập trực tiếp đường dẫn vào ô rồi bấm **Kiểm tra** → nhận diện đúng thư mục là repo hay chưa là repo.
- [ ] Nhập đường dẫn **ngoài** `GIT_GUI_ALLOWED_ROOTS` (vd. `C:\Windows`) → bị từ chối với thông báo lỗi rõ ràng.
- [ ] Thử đường dẫn có ký tự `../` (path traversal) → bị chặn.
- [ ] Thư mục tên có **dấu tiếng Việt** và **khoảng trắng** → mở và kiểm tra bình thường.
- [ ] Thư mục đã là repo → hiển thị nhãn `(repo)`.

## 4. Khởi tạo Repo (`/api/init`)
- [ ] Chọn thư mục chưa phải repo → hiện nút **Khởi tạo repo**.
- [ ] Tick sẵn "Add tất cả file sau khi tạo" → tạo xong có `.git` và các file đã được stage.
- [ ] Bỏ tick "Add tất cả file sau khi tạo" → tạo xong có `.git`, các file chưa bị stage.
- [ ] Thử gọi init trên thư mục đã là repo → báo lỗi hợp lệ, không ghi đè dữ liệu.

## 5. Danh tính Git (`/api/identity`)
- [ ] Nhập tên và email hợp lệ → lưu thành công (`git config --global`).
- [ ] Để trống tên hoặc email → không cho lưu / báo lỗi rõ ràng.
- [ ] Docker: tắt `docker compose down` rồi bật lại `docker compose up -d` → vẫn giữ tên/email (volume `git-config`).
- [ ] Docker: chạy `docker compose down -v` rồi bật lại → mất tên/email đã lưu (đúng kỳ vọng).

## 6. Trạng thái, Stage & Commit (`/api/status`, `/api/add`, `/api/commit`)
- [ ] Chưa có tên/email git → nút **Commit** bị vô hiệu hóa; gọi thẳng API `/api/commit` báo lỗi *"Chưa cấu hình user.name và user.email"*.
- [ ] Chưa stage file nào → nút **Commit** bị vô hiệu hóa.
- [ ] Chưa nhập nội dung commit → nút **Commit** bị vô hiệu hóa.
- [ ] Tạo file mới, sửa file cũ, xoá file → bấm **Add tất cả (git add .)** → danh sách file staged cập nhật đúng.
- [ ] Nhập nội dung commit (có dấu tiếng Việt, ký tự đặc biệt) và bấm **Commit** → commit thành công, working tree sạch.
- [ ] Đủ 3 điều kiện (identity + staged + message) nhưng bấm Commit liên tục → không tạo commit trùng.

## 7. Lịch sử Commit (`/api/log`)
- [ ] Repo mới chưa có commit nào → hiển thị trạng thái trống, không lỗi.
- [ ] Repo có hơn 20 commit → tải 20 commit mới nhất, bấm **Xem thêm** tải tiếp đúng thứ tự.
- [ ] Bấm vào một commit bất kỳ → mở đúng diff của commit đó.
- [ ] Kiểm tra hiển thị mã commit, nội dung, tác giả, thời gian.

## 8. Diff (`/api/diff`)
- [ ] Xem thay đổi **chưa add** → dòng thêm tô xanh, dòng xoá tô đỏ.
- [ ] Xem thay đổi **đã add** → hiển thị đúng phần đã stage.
- [ ] Xem diff **giữa 2 commit** → hiển thị đúng thay đổi.
- [ ] Lọc theo file → chỉ hiện diff của file đó.
- [ ] File có nút **Blame** → bấm vào chuyển sang mục Blame đúng file.
- [ ] Không có thay đổi nào → hiển thị thông báo trống dễ hiểu.

## 9. Blame (`/api/blame`)
- [ ] Nhập đường dẫn file hợp lệ trong repo → hiển thị từng dòng với commit, tác giả, thời gian.
- [ ] Giới hạn khoảng dòng (từ dòng A đến dòng B) → chỉ hiển thị đúng khoảng đó.
- [ ] File có dòng mới sửa chưa commit → dòng đó được tô vàng.
- [ ] Nhập đường dẫn file không tồn tại / ngoài repo → báo lỗi rõ ràng.

## 10. Khôi phục nhiều tệp (`/api/explorer`, `/api/restore`)
- [ ] Vào tab **Khôi phục**, chọn **Nhiều tệp**, chọn commit đích.
- [ ] Tích từng tệp lẻ → hộp xác nhận liệt kê đúng danh sách tệp.
- [ ] Tích cả thư mục → tự chọn các tệp Git đang theo dõi trong thư mục đó.
- [ ] Chọn tệp **đang có thay đổi chưa commit** → yêu cầu phải bị từ chối.
- [ ] Chọn tệp **không tồn tại ở commit đích** → yêu cầu phải bị từ chối.
- [ ] Xác nhận khôi phục trên tệp sạch → tệp được khôi phục đúng nội dung ở commit đích.

## 11. Phân tích Codebase (`/api/analysis/scan`, `/api/analysis/demo`, `/api/analysis/analyze`, `/api/analysis/export`)
- [ ] Bấm biểu tượng thứ 4 dưới **History** (*Phân tích Codebase*) → cột sidebar và thanh tab chính của Git GUI tự ẩn, sơ đồ bung toàn bộ chiều ngang vùng làm việc.
- [ ] Khi đã mở một repo Git → mặc định tự động quét và vẽ sơ đồ của repo hiện tại (không tự mở dự án mẫu).
- [ ] Khi chưa mở repo nào → hiển thị thẻ nhắc *"Chưa mở repository"* kèm nút **Mở thư mục…**; chọn mở một repo hợp lệ sẽ tự động quét và vẽ sơ đồ.
- [ ] Đổi sang repo khác từ thanh chọn repo phía trên → sơ đồ tự cập nhật theo repo mới.
- [ ] Trên sơ đồ Canvas: phóng to/thu nhỏ bằng cuộn chuột, kéo nền trống để pan, bấm **Vừa màn hình**, bấm/kéo **Minimap** để di chuyển khung nhìn.
- [ ] Khi đang thu nhỏ toàn bộ repo lớn, bấm trực tiếp vào node tệp, node API, bảng DB, tâm folder hoặc vùng bao (hull) của folder → chọn được đúng đối tượng và mở bảng **Inspector** bên phải (không bị trượt vùng bấm hoặc nhầm rung chuột nhẹ thành kéo).
- [ ] Double-click vào folder (tâm hoặc vùng bao) → camera phóng tới cụm folder đó; kéo node hoặc folder di chuyển được cụm tương ứng.
- [ ] Trong cây thư mục bên trái: bấm folder → thu gọn/mở rộng, phóng tới cụm và mở Inspector của folder; bấm tệp → chọn node và hiển thị mã nguồn cùng huy hiệu dòng liên kết.
- [ ] Lọc theo chip ngôn ngữ, ô tìm kiếm theo tên/đường dẫn, và các ô bật/tắt (liên kết code, đường nối folder, viền dự án gốc, hiện toàn bộ tên file) → sơ đồ cập nhật tức thì.
- [ ] Bấm nút **Mẫu** → tải thành công dự án mẫu từ `GET /api/analysis/demo`.
- [ ] Thử sửa mã trực tiếp trong Inspector (`Lưu (Ctrl+S)`), tạo/đổi tên/xóa tệp hoặc thư mục tạm, hoặc kéo thả thư mục từ máy → gọi `POST /api/analysis/analyze` và tính lại liên kết chính xác.
- [ ] Menu **Xuất**:
  - [ ] **Xuất ảnh PNG** → tải được ảnh chụp sơ đồ hiện tại.
  - [ ] **Xuất 1 file HTML** → mở trực tiếp file tải về (qua `file://` không cần server) vẫn xem và bấm vào node/Inspector được.
  - [ ] **Xuất bộ HTML + CSS + JS** → tạo/tải đủ 3 tệp `index.html`, `styles.css`, `diagram.js`.
- [ ] Bảo mật & kiểm tra lỗi:
  - [ ] Quét đường dẫn ngoài `GIT_GUI_ALLOWED_ROOTS` (qua ô quét hoặc `GET /api/analysis/scan?dir=...`) → bị chặn với thông báo lỗi rõ ràng.
  - [ ] Gọi `GET /api/analysis/scan` thiếu `dir`, hoặc `POST /api/analysis/analyze` / `/export` thiếu mảng `files` → trả mã `400`; `POST` sai `Content-Type` → trả mã `415`.
- [ ] Chuyển qua lại giữa tab **Phân tích Codebase** và **Explorer / Changes / History** → sidebar và các tab Code/So sánh/Khôi phục hiện lại bình thường, không vỡ bố cục hay xung đột CSS.
- [ ] Chạy bộ test backend (`vendor/bin/phpunit`) → toàn bộ 45 test (306 assertion) đều qua.

## 12. Mẫu báo lỗi (Bug Report)
Mỗi lỗi phát hiện, vui lòng ghi theo mẫu:
- **Tiêu đề**: Mô tả ngắn gọn lỗi
- **Môi trường**: OS / cách chạy (XAMPP, PHP, Docker) / trình duyệt
- **Các bước tái hiện**: 1 → 2 → 3
- **Kết quả mong đợi**: ...
- **Kết quả thực tế**: ... (kèm ảnh chụp màn hình hoặc log/JSON trả về)
- **Mức độ**: Nghiêm trọng / Cao / Trung bình / Thấp
