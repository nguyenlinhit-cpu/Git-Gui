<?php

declare(strict_types=1);

/*
 * FILE NÀY LÀ "CỬA CHÍNH" CỦA PHẦN MÁY CHỦ (backend).
 *
 * Hình dung ứng dụng như một nhà hàng:
 *   - Trình duyệt (trang web bạn thấy) là KHÁCH, gửi "yêu cầu" (request) tới đây.
 *   - File này là LỄ TÂN: nhận yêu cầu, xem khách muốn gì, rồi chuyển cho đúng người xử lý.
 *   - Kết quả được gửi lại cho khách dưới dạng JSON (một kiểu văn bản có cấu trúc mà máy dễ đọc).
 *
 * Mỗi lần trình duyệt gọi tới máy chủ, file này chạy từ trên xuống dưới đúng một lần:
 *   1. Đọc yêu cầu (địa chỉ nào, gửi kèm dữ liệu gì).
 *   2. Nếu địa chỉ KHÔNG bắt đầu bằng /api/... (ví dụ: trang web, ảnh, file .js) thì
 *      để máy chủ PHP tự gửi file giao diện trong thư mục frontend.
 *   3. Nếu là /api/... thì: kiểm tra an toàn -> tìm chương trình git -> gọi hàm xử lý tương ứng.
 *   4. Gửi kết quả về. Nếu có lỗi ở bất kỳ bước nào thì gửi thông báo lỗi dễ hiểu.
 *
 * Phần xử lý thật nằm trong thư mục src/:
 *   - Http/         : đọc yêu cầu, kiểm tra an toàn, gửi trả lời.
 *   - Git/          : từng chức năng git (xem trạng thái, add, commit, lịch sử, ...).
 *   - Machine/      : duyệt thư mục trên máy và giới hạn vùng được phép truy cập.
 */
use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRunner;
use App\GitHub\AuthenticateGitHub;
use App\GitHub\GitHubException;
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\RequestGuard;
use App\Machine\Directories\DirectoryException;
use App\Machine\Directories\PathGuard;

// Thư mục gốc của dự án (thư mục cha của backend/).
$projectRoot = dirname(__DIR__);
// Nạp "autoload": nhờ nó, khi code nhắc tới một class (vd. GitRunner) thì PHP tự tìm và mở đúng file.
require $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

// Bước 1: tra bảng ROUTES trước để chọn giới hạn body phù hợp (API phân tích codebase nhận payload lớn hơn).
$rawPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$pathKey = is_string($rawPath) ? $rawPath : '';
$action = ApiController::ROUTES[$pathKey] ?? null;
if ($action === null) {
    // Bước 2: không phải API -> trả false để máy chủ PHP tự gửi file giao diện (html, js) cho trình duyệt.
    return false;
}
$maxBody = in_array($pathKey, ['/api/analysis/analyze', '/api/analysis/export'], true)
    ? Request::MAX_ANALYSIS_BODY
    : Request::MAX_BODY;
$request = Request::fromGlobals($maxBody);

// Đọc file cấu hình (đường dẫn git, thời gian chờ, các thư mục được phép, ...).
$config = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

// Bước 3: xử lý. Mọi lỗi xảy ra bên trong "try" sẽ được bắt ở các khối "catch" bên dưới.
try {
    // Kiểm tra an toàn: chỉ chấp nhận yêu cầu từ chính trang Git GUI trên máy này.
    (new RequestGuard($config['allowed_hosts'] ?? RequestGuard::DEFAULT_HOSTS))->check($request);

    // Tìm chương trình git trên máy, rồi chuẩn bị "người xử lý" (controller) với đủ đồ nghề.
    $locator = new GitLocator($config);
    $controller = new ApiController(
        $request,
        PathGuard::fromConfig($config, $projectRoot),
        $locator,
        new GitRunner($locator->locate(), (int) $config['git_timeout']),
        getcwd() ?: $projectRoot,
        new AuthenticateGitHub(null, null, is_string($config['github_client_id'] ?? null) ? $config['github_client_id'] : null),
    );

    // Gọi đúng hàm theo tên đã tra ở trên (vd. $controller->status()).
    $result = $controller->{$action}();
    if (isset($result['__binary']) && is_array($result['__binary'])) {
        $bin = $result['__binary'];
        $body = is_string($bin['body'] ?? null) ? $bin['body'] : '';
        $filename = is_string($bin['filename'] ?? null) && $bin['filename'] !== '' ? $bin['filename'] : 'archive.zip';
        $asciiFallback = preg_replace('/[^A-Za-z0-9._()-]+/', '_', $filename) ?: 'archive.zip';
        http_response_code(200);
        header('Content-Type: ' . (is_string($bin['contentType'] ?? null) ? $bin['contentType'] : 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . $asciiFallback . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Content-Length: ' . strlen($body));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo $body;
    } else {
        JsonResponse::send(['ok' => true] + $result);
    }
} catch (HttpException $ex) {
    // Lỗi do yêu cầu sai (thiếu tham số, sai cách gọi, bị chặn vì không an toàn, ...).
    JsonResponse::send(['ok' => false, 'error' => $ex->getMessage()] + $ex->extra, $ex->status, $ex->headers);
} catch (GitHubException $ex) {
    JsonResponse::send(['ok' => false, 'error' => $ex->getMessage()], $ex->status);
} catch (GitException | DirectoryException $ex) {
    // Giữ cùng định dạng lỗi cho thao tác thư mục và lệnh Git.
    // Riêng /api/check: lỗi ở đây nghĩa là máy không có git -> lỗi phía máy chủ (mã 500).
    $status = $action === 'check' ? 500 : 400;
    JsonResponse::send([
        'ok' => false,
        'error' => $ex->getMessage(),
        'exitCode' => $ex->exitCode ?? null,
        'stderr' => ($ex->stderr ?? '') === '' ? null : $ex->stderr,
    ], $status);
} catch (\Throwable $ex) {
    // Mọi lỗi bất ngờ khác: báo "lỗi máy chủ" thay vì để trang web nhận về một trang trắng.
    JsonResponse::send(['ok' => false, 'error' => 'Lỗi máy chủ: ' . $ex->getMessage()], 500);
}
