<?php



declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/router.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "cửa chính" (lễ tân) của toàn bộ máy chủ PHP (backend).
 *   Hãy tưởng tượng ứng dụng như một nhà hàng:
 *     - Trình duyệt (giao diện web bạn bấm nút) là KHÁCH gửi yêu cầu (HTTP request).
 *     - File `router.php` này là LỄ TÂN: đón mọi yêu cầu, phân loại xem khách xin xem
 *       file tĩnh (HTML/CSS/JS/ảnh) hay gọi API xử lý dữ liệu (`/api/...`), kiểm tra
 *       an ninh, giao việc cho đúng nhân viên, rồi đóng gói kết quả (JSON hoặc file tải về)
 *       trả lại cho khách.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi bởi: Máy chủ PHP tích hợp (`php -S ... -t frontend backend/router.php`)
 *     cho MỌI đường dẫn mà trình duyệt truy cập.
 *   - Gọi tới:
 *     + `vendor/autoload.php` (tự động nạp các class PHP theo chuẩn Composer).
 *     + `backend/config/app.php` (đọc bảng cấu hình).
 *     + `App\Http\ApiController::ROUTES` và các hàm action tương ứng trên `ApiController`.
 *     + `App\Http\Request::fromGlobals()` (đóng gói yêu cầu HTTP).
 *     + `App\Http\RequestGuard::check()` (kiểm tra bảo mật Host/Origin/Content-Type).
 *     + `App\Machine\Directories\PathGuard::fromConfig()` (hàng rào giới hạn thư mục).
 *     + `App\Git\GitLocator`, `App\Git\GitRunner` (tìm và chạy lệnh Git).
 *     + `App\GitHub\Auth\AuthenticateGitHub` (xác thực tài khoản GitHub).
 *     + `App\Http\JsonResponse::send()` (gửi dữ liệu JSON chuẩn UTF-8 về trình duyệt).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Nạp autoload của Composer để PHP biết cách tìm mọi class trong `src/`.
 *   2. Lấy đường dẫn URL người dùng gọi, tra trong bảng `ApiController::ROUTES`:
 *      - Nếu KHÔNG có trong bảng API -> trả `false` để máy chủ PHP tự gửi file tĩnh
 *        trong thư mục `frontend/` (như `index.html`, `app.js`, file `.css`).
 *      - Nếu CÓ trong bảng API -> xác định giới hạn dung lượng dữ liệu gửi lên (32 MB cho
 *        API phân tích mã nguồn, 1 MB cho các API còn lại) và tạo đối tượng `Request`.
 *   3. Đọc cấu hình từ `backend/config/app.php`.
 *   4. Trong khối `try`:
 *      - Cho `RequestGuard` kiểm tra an toàn yêu cầu.
 *      - Khởi tạo `GitLocator`, `PathGuard`, `GitRunner`, `AuthenticateGitHub`, và `ApiController`.
 *      - Gọi động đúng phương thức xử lý (`$controller->{$action}()`).
 *      - Nếu kết quả chứa khóa `__binary` (như tải file ZIP từ GitHub) -> đặt header tải file
 *        và xuất trực tiếp dữ liệu nhị phân. Ngược lại -> gửi JSON kèm `'ok' => true`.
 *   5. Nếu có lỗi ở bất kỳ bước nào, các khối `catch` sẽ phân loại lỗi (`HttpException`,
 *      `GitHubException`, `GitException | DirectoryException`, hoặc lỗi bất ngờ `\Throwable`)
 *      và trả về JSON báo lỗi rõ ràng với mã trạng thái HTTP phù hợp.
 * ============================================================================
 */
use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRunner;
use App\GitHub\Auth\AuthenticateGitHub;
use App\GitHub\GitHubException;
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\RequestGuard;
use App\Machine\Directories\DirectoryException;
use App\Machine\Directories\PathGuard;

// Bước 1: Xác định thư mục gốc của dự án (cha của backend/) và nạp file autoload của Composer.
$projectRoot = dirname(__DIR__);
// Autoload giúp khi code gọi tới bất kỳ class nào (vd. GitRunner), PHP sẽ tự động tìm và nạp file đó.
require $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

// Bước 2: Tách phần đường dẫn (bỏ phần ?tham_so=...) và tra cứu trong bảng ApiController::ROUTES.
// Phải tra trước khi đọc body để biết API này có cần giới hạn dung lượng lớn hơn (32 MB) hay không.
$rawPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$pathKey = is_string($rawPath) ? $rawPath : '';
$action = ApiController::ROUTES[$pathKey] ?? null;
if ($action === null) {
    // Không phải đường dẫn API -> trả về false để máy chủ PHP tự phục vụ file tĩnh (HTML/CSS/JS) từ frontend/.
    return false;
}
// Chọn mức giới hạn kích thước dữ liệu gửi lên (POST body): 32 MB cho 2 API phân tích codebase, 1 MB cho các API khác.
$maxBody = in_array($pathKey, ['/api/analysis/analyze', '/api/analysis/export'], true)
    ? Request::MAX_ANALYSIS_BODY
    : Request::MAX_BODY;
// Đóng gói thông tin từ biến toàn cục của PHP ($_SERVER, $_GET, php://input) thành đối tượng Request.
$request = Request::fromGlobals($maxBody);

// Bước 3: Đọc file cấu hình (đường dẫn git, thời gian chờ, thư mục cho phép, host cho phép, GitHub Client ID).
$config = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

// Bước 4: Thực thi xử lý API trong khối try/catch để mọi lỗi đều được chuyển thành phản hồi JSON dễ hiểu.
try {
    // Lớp bảo vệ: chỉ cho phép yêu cầu gửi từ chính máy cục bộ và đúng định dạng an toàn.
    (new RequestGuard($config['allowed_hosts'] ?? RequestGuard::DEFAULT_HOSTS))->check($request);

    // Khởi tạo bộ tìm Git và "quầy phục vụ" ApiController với đầy đủ các công cụ cần thiết.
    $locator = new GitLocator($config);
    $controller = new ApiController(
        $request,
        PathGuard::fromConfig($config, $projectRoot),
        $locator,
        new GitRunner($locator->locate(), (int) $config['git_timeout']),
        getcwd() ?: $projectRoot,
        new AuthenticateGitHub(null, null, is_string($config['github_client_id'] ?? null) ? $config['github_client_id'] : null),
    );

    // Gọi động hàm xử lý tương ứng trên ApiController (ví dụ: '/api/status' -> $controller->status()).
    $result = $controller->{$action}();
    if (isset($result['__binary']) && is_array($result['__binary'])) {
        // Nhánh đặc biệt: API trả về tệp nhị phân để trình duyệt tải xuống (ví dụ: tải mã nguồn dạng .zip).
        $bin = $result['__binary'];
        $body = is_string($bin['body'] ?? null) ? $bin['body'] : '';
        $filename = is_string($bin['filename'] ?? null) && $bin['filename'] !== '' ? $bin['filename'] : 'archive.zip';
        // Tạo tên file dự phòng chỉ chứa ký tự ASCII an toàn cho các trình duyệt cũ, đồng thời kèm tên UTF-8 chuẩn RFC 5987.
        $asciiFallback = preg_replace('/[^A-Za-z0-9._()-]+/', '_', $filename) ?: 'archive.zip';
        http_response_code(200);
        header('Content-Type: ' . (is_string($bin['contentType'] ?? null) ? $bin['contentType'] : 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . $asciiFallback . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Content-Length: ' . strlen($body));
        // Chống trình duyệt tự đoán sai định dạng file và không lưu đệm (cache) file tải xuống.
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo $body;
    } else {
        // Nhánh thông thường: gắn thêm cờ 'ok' => true và gửi dữ liệu dạng JSON về giao diện.
        JsonResponse::send(['ok' => true] + $result);
    }
} catch (HttpException $ex) {
    // Lỗi liên quan đến yêu cầu HTTP (sai method, thiếu tham số, body quá lớn, bị RequestGuard chặn, ...).
    JsonResponse::send(['ok' => false, 'error' => $ex->getMessage()] + $ex->extra, $ex->status, $ex->headers);
} catch (GitHubException $ex) {
    // Lỗi phát sinh khi giao tiếp với GitHub API (chưa đăng nhập, hết hạn token, không có quyền, ...).
    JsonResponse::send(['ok' => false, 'error' => $ex->getMessage()], $ex->status);
} catch (GitException | DirectoryException $ex) {
    // Lỗi khi chạy lệnh Git hoặc truy cập thư mục (dùng chung định dạng trả về để frontend dễ hiển thị).
    // Riêng với API /api/check: lỗi tại đây thường là do máy chưa cài Git -> trả mã 500 (lỗi máy chủ) thay vì 400.
    $status = $action === 'check' ? 500 : 400;
    JsonResponse::send([
        'ok' => false,
        'error' => $ex->getMessage(),
        'exitCode' => $ex->exitCode ?? null,
        'stderr' => ($ex->stderr ?? '') === '' ? null : $ex->stderr,
    ], $status);
} catch (\Throwable $ex) {
    // Mọi lỗi bất ngờ khác không nằm trong các loại trên: trả JSON báo lỗi máy chủ (mã 500) để giao diện không bị trắng trang.
    JsonResponse::send(['ok' => false, 'error' => 'Lỗi máy chủ: ' . $ex->getMessage()], 500);
}
