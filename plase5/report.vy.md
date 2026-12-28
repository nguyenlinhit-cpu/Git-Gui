# Báo cáo giai đoạn 5 — Backend phân tích kiến trúc Codebase

**Người thực hiện** — Vỹ 26/12/2026

## Tổ chức module phân tích trong backend

Xây dựng mới nhóm tính năng phân tích mã nguồn đặt riêng trong `backend/src/CodebaseAnalysis/` (ngang hàng với `Git`, `Http` và `Machine`, cấu trúc phẳng không chia thư mục con, dùng chung namespace `App\CodebaseAnalysis` theo chuẩn PSR-4 hiện có). Không bổ sung thêm thư viện ngoài.

Các lớp nghiệp vụ đã xây dựng gồm:

- **Quét thư mục và chuẩn hóa đường dẫn**: `ScanDirectoryService` duyệt đệ quy thư mục dự án (bỏ qua symlink, thư mục bỏ qua như `vendor`, `node_modules`, `.git`, giới hạn tối đa 2000 tệp và 512 KB/tệp văn bản); `PathUtils` phân loại ngôn ngữ, nhận diện tệp nhị phân và chuẩn hóa đường dẫn tương đối.
- **Trích xuất và liên kết tham chiếu mã nguồn**: `ExtractReferencesService`, `ExtractPhpReferencesService`, `ExtractJsReferencesService`, `ResolveReferenceService` và `LinkGlobalJsService` phân tích các liên kết `require`/`include`, `use`, `import`, gọi hàm/API, đường dẫn HTML/CSS và chuẩn hóa về nút đích trong đồ thị.
- **Phân tích cơ sở dữ liệu SQL**: `SqlParserUtils`, `ParseSqlSchemaService` và `LinkSqlQueriesService` đọc định nghĩa bảng/cột/khóa chính/khóa ngoại (MySQL và PostgreSQL) rồi nối các tệp mã nguồn có câu truy vấn tới bảng tương ứng.
- **Dựng đồ thị & dữ liệu mẫu**: `FolderRegistry`, `GraphBuilder`, `AnalyzeCodebaseService` và `GetDemoCodebaseService` gom các nút thư mục, tệp, API, bảng DB và cạnh phụ thuộc thành JSON thống nhất kèm thống kê tổng số thư mục, tệp, liên kết và phân bố ngôn ngữ.
- **Đóng gói xuất web offline**: `BuildWebExportService` hỗ trợ ghép dữ liệu đồ thị cùng bộ tài nguyên giao diện (`frontend/public/analysis/`) thành 1 tệp HTML độc lập và bộ 3 tệp `index.html`, `styles.css`, `diagram.js` (sẽ hoạt động đầy đủ sau khi frontend hoàn thiện thư mục tài nguyên giao diện).

## Mở rộng HTTP API và bảo mật

Đăng ký 4 endpoint mới trong [ApiController.php](../backend/src/Http/ApiController.php) và [router.php](../backend/router.php), vẫn đi qua `RequestGuard` để chỉ nhận yêu cầu từ chính máy cục bộ:

- `GET /api/analysis/demo` — Trả về đồ thị mẫu (`graph`) để kiểm tra nhanh giao diện.
- `GET /api/analysis/scan?dir=...` (hoặc `cwd=...`) — Kiểm tra đường dẫn qua `PathGuard` (chỉ cho phép quét trong `allowed_roots`), quét thư mục và trả về `projectName`, `rootDir`, `extraFolders`, `truncated` và `graph`. Thiếu tham số trả mã `400`, thư mục ngoài vùng cho phép bị chặn qua `DirectoryException`.
- `POST /api/analysis/analyze` — Nhận JSON `{ projectName, files, extraFolders }` và trả về đồ thị `graph` đã phân tích lại.
- `POST /api/analysis/export` — Nhận JSON danh sách tệp, phân tích và trả về gói xuất offline (`singleHtml` và `files`).

Cập nhật [Request.php](../backend/src/Http/Request.php) bổ sung hằng số `MAX_ANALYSIS_BODY` (32 MB) áp dụng riêng cho `/api/analysis/analyze` và `/api/analysis/export` để nhận được payload dự án lớn, trong khi toàn bộ các API Git hiện có vẫn giữ giới hạn nghiêm ngặt 1 MB.

## Bàn giao cho phía frontend

- Thanh điều hướng bên trái đã chừa sẵn vị trí nút **Phân tích Codebase** ngay bên dưới **History** cùng vùng hiển thị `#view-analysis` trong [workspace.php](../frontend/views/workspace.php).
- Phần giao diện chi tiết (`frontend/public/analysis/`) để trống cho phía frontend chủ động thiết kế và nối trực tiếp với 4 endpoint `/api/analysis/*` ở trên.

## Kiểm thử

- Viết bộ kiểm thử đơn vị và tích hợp tại [CodebaseAnalysisTest.php](../backend/tests/CodebaseAnalysisTest.php), bao gồm:
  - Phân tích dữ liệu mẫu sinh đủ nút thư mục, tệp và liên kết phụ thuộc.
  - Kiểm tra `BuildWebExportService` ghép tài nguyên phẳng thành HTML đơn và bộ 3 tệp, lược bỏ cú pháp ES module, đồng thời báo lỗi rõ ràng khi thiếu tài nguyên frontend.
  - Kiểm tra các endpoint `analysisDemo`, `analysisScan`, `analysisAnalyze`, `analysisExport`: thành công, thiếu tham số (`400`), và chặn quét thư mục ngoài `allowed_roots`.
  - Kiểm tra giới hạn body `Request::json()` chặn vượt 1 MB ở chế độ mặc định nhưng cho phép khi dùng `MAX_ANALYSIS_BODY`.
- Toàn bộ bộ test PHPUnit trên PHP 8.3.38 đạt **45 test và 304 assertion** (tất cả qua), cùng kiểm tra cú pháp PHP (`php -l`) trên toàn bộ tệp backend mới và sửa đổi.
