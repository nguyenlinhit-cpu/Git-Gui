# Báo cáo giai đoạn 6 — Review tích hợp chức năng Phân tích Codebase

**Người thực hiện** — Linh (Trưởng nhóm / Maintainer)  
**Ngày thực hiện** — 27/12/2026

## Phạm vi review

Rà soát toàn bộ tính năng **Phân tích Codebase** sau khi tích hợp vào Git GUI, gồm phần backend của Vỹ ([plase5/report.vy.md](../plase5/report.vy.md)), phần frontend của Trí ([plase6/report.tri.md](report.tri.md)) và bộ hạng mục kiểm thử bổ sung trong [TEST_PLAN.md](../TEST_PLAN.md).

## Đánh giá kiến trúc & tổ chức mã nguồn

- **Tách riêng backend/frontend và cấu trúc phẳng**: `backend/src/CodebaseAnalysis/` (15 tệp PHP, namespace `App\CodebaseAnalysis` theo PSR-4 hiện có) và `frontend/public/analysis/` (19 tệp gồm `index.html`, 4 CSS, 14 module JS) đều được tổ chức phẳng, không tạo thư mục con bên trong, tách biệt hoàn toàn với `Git/`, `Machine/`, `Http/` và các nhóm frontend hiện có.
- **Không phát sinh thư viện ngoài**: Backend chạy thuần PHP 8.2+, frontend dùng ES module thuần; `composer.json` và `composer.lock` không bị phình phụ thuộc.
- **Tách biệt CSS khi tích hợp**: Giao diện phân tích nhúng trong `<iframe>` ở `#view-analysis` ([workspace.php](../frontend/views/workspace.php)) và tự ẩn `.sidebar` + `.main-tabs` ([app.js](../frontend/public/app.js)), tránh xung đột biến màu/bố cục với [style.css](../frontend/public/style.css) của Git GUI và tận dụng trọn chiều ngang cho sơ đồ.

## Đánh giá bảo mật & tương thích

- **Kiểm soát truy cập đường dẫn**: `GET /api/analysis/scan` kiểm tra tham số `dir`/`cwd` qua `PathGuard` trước khi gọi `ScanDirectoryService`, đảm bảo không quét vượt ra ngoài `allowed_roots`.
- **Bảo vệ HTTP & giới hạn dung lượng**: Toàn bộ 4 endpoint `/api/analysis/{demo,scan,analyze,export}` đi qua `RequestGuard` (chặn Host/Origin ngoài máy cục bộ, yêu cầu `Content-Type: application/json` cho `POST`). Giới hạn `Request::MAX_ANALYSIS_BODY` (32 MB) chỉ mở riêng cho `/api/analysis/analyze` và `/api/analysis/export` trong [router.php](../backend/router.php) và [Request.php](../backend/src/Http/Request.php), giữ nguyên mức 1 MB cho các API Git còn lại.
- **Tương thích desktop Tauri**: `graph_api_client.js` ưu tiên tái dùng `window.parent.fetch` khi cùng origin để tự động mang theo header mã phiên `X-Git-Gui-Desktop`; luồng trao đổi `postMessage` giữa Git GUI và iframe kiểm tra đúng `event.origin === window.location.origin`.

## Rà soát trải nghiệm người dùng

- **Mặc định theo repo đang mở**: Tab **Phân tích Codebase** dưới **History** tự quét repo hiện tại (`repoCwd`) thay vì tự tải dự án mẫu; khi chưa mở repo sẽ hiện thẻ nhắc mở repository (`#analysis-empty`) kèm nút **Mở thư mục…** và tự cập nhật khi người dùng đổi repo ([open-repository.js](../frontend/public/repository/open-repository.js)).
- **Gọn bố cục làm việc**: Đã gỡ phần sidebar trung gian trùng lặp để chỉ giữ cây thư mục và thanh công cụ ngay trong không gian sơ đồ.
- **Khả năng tương tác trên sơ đồ lớn**: Đã kiểm tra phần hiệu chỉnh trong `constellation_graph.js` — chuyển hit-test sang hệ tọa độ pixel màn hình (`16px` cho node, `22px` cho tâm folder), hỗ trợ bấm trực tiếp vùng bao (hull) của folder, tăng ngưỡng kéo lên `6px`, xử lý `pointercancel` với `touch-action: none` và gắn `ResizeObserver` đồng bộ kích thước canvas trong iframe.

## Kết quả kiểm tra

| Nội dung | Kết quả |
|---|---|
| Cấu trúc phẳng không thư mục con (`backend/src/CodebaseAnalysis`, `frontend/public/analysis`) | Đạt (0 thư mục con). |
| PHPUnit 11.5.58 trên PHP 8.3.38 (`vendor/bin/phpunit`) | Đạt **45 test và 306 assertion**, gồm kiểm tra `PathGuard`, giới hạn body `Request` và `POST /api/analysis/export` đọc trực tiếp tài nguyên phẳng của frontend ([CodebaseAnalysisTest.php](../backend/tests/CodebaseAnalysisTest.php)). |
| Kế hoạch kiểm thử thủ công | Đã bổ sung Mục 11 cho toàn bộ luồng UI, xuất file và bảo mật trong [TEST_PLAN.md](../TEST_PLAN.md). |
| Kiểm tra trực quan trên trình duyệt thật / WebView desktop | Chưa xác nhận ở bản cuối (cần tester chạy theo Mục 11 của `TEST_PLAN.md`). |

## Lưu ý & việc cần theo dõi tiếp

- **Đóng gói desktop**: Cần chạy lại script build gói desktop (`desktop/package-linux.sh` / `desktop/package-windows.ps1`) để đưa `backend/src/CodebaseAnalysis/` và `frontend/public/analysis/` vào bản phát hành mới và kiểm tra trực tiếp trong WebView.
- **Cấu hình PHP khi nhận payload lớn**: Trên XAMPP/Windows, nếu gửi repo lớn qua `POST /api/analysis/analyze` hoặc `/export`, cần đảm bảo `post_max_size` trong `php.ini` đạt tối thiểu `32M` để tương ứng `Request::MAX_ANALYSIS_BODY`.
- **Đồng bộ danh sách tệp xuất offline**: `BuildWebExportService` đọc danh sách tệp phẳng cố định (`STYLE_FILES`, `VIEWER_JS_FILES`) trong `frontend/public/analysis/`; mọi thay đổi tên hoặc thêm tệp frontend về sau cần cập nhật đồng bộ tại lớp này.
- **Tích hợp kiểm tra JS**: `flake.nix` hiện chỉ cài PHP/Composer/Rust/GTK nên chưa có bước kiểm tra cú pháp JS tự động trong CI/dev shell; cân nhắc bổ sung nếu tiếp tục mở rộng frontend.

## Kết luận review

Chức năng đạt yêu cầu về cấu trúc phẳng, bảo mật API, tách biệt giao diện và qua toàn bộ bộ test tự động backend (`45/45` test). Chấp nhận hợp nhất vào nhánh làm việc sau khi hoàn tất lượt kiểm thử thủ công trên trình duyệt/WebView theo Mục 11 của [TEST_PLAN.md](../TEST_PLAN.md).
