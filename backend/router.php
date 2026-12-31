<?php
/**
 * Làm gì: Nhận yêu cầu từ giao diện, kiểm tra an toàn và gửi kết quả hoặc lỗi cho đúng chức năng.
 * Dùng đến:
 * - backend/src/Http/ApiController.php: chuyển yêu cầu từ giao diện đến đúng nhóm Git, GitHub, phân tích mã nguồn hoặc chọn thư mục.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 * - backend/src/Http/RequestGuard.php: chặn yêu cầu đến từ trang lạ hoặc gửi sai loại dữ liệu.
 * - backend/src/Git/GitLocator.php: tìm chương trình Git chạy được và ưu tiên bản đã có trên máy.
 * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
 * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
 * - backend/src/GitHub/Auth/AuthenticateGitHub.php: quản lý đăng nhập, đăng xuất và thông tin tài khoản GitHub đang dùng.
 * - backend/src/Http/JsonResponse.php: gửi kết quả hoặc lỗi cho giao diện dưới dạng JSON (văn bản dữ liệu có cấu trúc).
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/Machine/Directories/DirectoryException.php: giữ thông báo lỗi khi không thể truy cập thư mục được chọn.
 */




declare(strict_types=1);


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
