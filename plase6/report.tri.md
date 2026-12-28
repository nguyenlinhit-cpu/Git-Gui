# Báo cáo giai đoạn 6 — Frontend Phân tích Codebase

**Người thực hiện** — Trí

## Tổ chức mã nguồn frontend

- Tạo thư mục phẳng `frontend/public/analysis/` ngang hàng với `changes/`, `files/`, `history/` và `repository/`, không chia thư mục con bên trong.
- Toàn bộ 19 tệp được đặt trực tiếp trong `frontend/public/analysis/` gồm: trang giao diện `index.html`, 4 tệp CSS (`base.css`, `explorer.css`, `inspector.css`, `overlays.css`) và 14 module JavaScript ES (`main.js`, `graph_api_client.js`, `node_styles.js`, `compute_layout_service.js`, `step_physics_service.js`, `draw_nodes_service.js`, `render_canvas_service.js`, `render_minimap_service.js`, `constellation_graph.js`, `read_browser_files_service.js`, `render_explorer_ui.js`, `render_code_viewer_ui.js`, `render_inspector_ui.js`, `download_export_service.js`).

## Tích hợp vào Git GUI

- Bổ sung nút **Phân tích Codebase** (`data-side-tab="analysis"`) ngay bên dưới mục **History** trên thanh điều hướng bên trái và vùng hiển thị `#view-analysis` trong [workspace.php](../frontend/views/workspace.php).
- Khi chọn chế độ phân tích, [app.js](../frontend/public/app.js) ẩn cột `.sidebar` và thanh tab chính `.main-tabs` của Git GUI để sơ đồ sử dụng toàn bộ chiều ngang không gian làm việc, đồng thời nhúng `analysis/index.html` qua `<iframe>` (`.analysis-frame` trong [style.css](../frontend/public/style.css)) nhằm tách biệt hoàn toàn CSS với giao diện chính.
- Đặt hành vi mặc định tự quét repository đang mở (`?dir=<repoCwd>`) và tự cập nhật qua `postMessage` cùng origin khi người dùng đổi repo trong [open-repository.js](../frontend/public/repository/open-repository.js). Khi chưa mở repository nào, giao diện hiển thị thẻ nhắc mở repo (`#analysis-empty`) kèm nút **Mở thư mục…**.

## Sơ đồ kiến trúc tương tác (Canvas & Minimap)

- Dựng bố cục phân cụm theo cây thư mục (`compute_layout_service.js`, `step_physics_service.js`) và vẽ vùng bao lồng nhau (convex hull), nút tệp phân biệt theo ngôn ngữ (`php`, `js`, `html`, `css`, `sql`, `other`), nút `api`, bảng `db` và mũi tên hướng phụ thuộc (`draw_nodes_service.js`, `render_canvas_service.js`, `node_styles.js`).
- Hỗ trợ kéo pan camera, phóng to/thu nhỏ theo con trỏ chuột, kéo di chuyển từng nút hoặc cả cụm thư mục con, tìm kiếm theo tên/đường dẫn, lọc theo ngôn ngữ, bật/tắt đường liên kết và điều hướng nhanh bằng minimap (`render_minimap_service.js`).
- Tối ưu thao tác chọn trên `constellation_graph.js`: tính vùng nhận bấm theo pixel màn hình (`16px` cho nút tệp/API/DB, `22px` cho tâm thư mục) để vẫn bấm chính xác khi thu nhỏ, hỗ trợ bấm trực tiếp vào vùng bao (hull) của thư mục hoặc double-click để phóng tới cụm, đặt ngưỡng kéo `6px` tránh hiểu nhầm rung chuột khi click, xử lý `pointercancel` kèm `touch-action: none` và dùng `ResizeObserver` tự đồng bộ kích thước canvas trong iframe.

## Cây thư mục, Inspector và xuất ngoại tuyến

- Xây dựng cây thư mục có đóng/mở, chọn thư mục để phóng tới cụm và mở bảng chi tiết, chọn tệp để nhảy tới nút tương ứng, đồng thời hỗ trợ kéo thả thư mục từ máy hoặc thêm/đổi tên/xóa tệp và thư mục tạm để mô phỏng cấu trúc (`render_explorer_ui.js`, `read_browser_files_service.js`).
- Xây dựng bảng chi tiết bên phải (`render_inspector_ui.js`, `render_code_viewer_ui.js`) hiển thị thống kê thư mục, danh sách cột/khóa chính/khóa ngoại cho bảng SQL, danh sách endpoint cho nút API, mã nguồn có đánh dấu dòng phát sinh liên kết và cho phép chỉnh sửa mã trực tiếp để gửi backend phân tích lại.
- Kết nối đầy đủ 4 endpoint `/api/analysis/scan`, `/api/analysis/demo`, `/api/analysis/analyze` và `/api/analysis/export` trong `graph_api_client.js`, ưu tiên dùng `window.parent.fetch` khi cùng origin để giữ header xác thực phiên trên bản desktop Tauri.
- Tích hợp xuất sơ đồ trong `download_export_service.js`: chụp ảnh PNG, tải 1 tệp HTML chạy ngoại tuyến hoặc lưu bộ 3 tệp `index.html`, `styles.css`, `diagram.js`.

## Kiểm thử

- Xác nhận cấu trúc phẳng không có thư mục con trong `frontend/public/analysis/`.
- Kiểm tra cú pháp PHP của [workspace.php](../frontend/views/workspace.php) và chạy toàn bộ bộ kiểm thử PHPUnit đạt **45 test và 306 assertion**, bao gồm kiểm tra `POST /api/analysis/export` đọc và đóng gói trực tiếp từ các tệp phẳng trong `frontend/public/analysis/`.
- Kiểm tra trực quan đầy đủ trên trình duyệt thật và WebView desktop cần xác nhận thêm trong phiên đồ họa.
