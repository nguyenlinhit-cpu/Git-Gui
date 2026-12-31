<?php
/**
 * Làm gì: Nhận yêu cầu đăng nhập, đăng xuất và kiểm tra tài khoản GitHub.
 * Dùng đến:
 * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub;

use App\Git\Identity\ConfigureGitIdentity;
use App\Http\EndpointController;

final class AuthController extends EndpointController
{
    public const ROUTES = [
        '/api/github/status' => 'githubStatus',
        '/api/github/login' => 'githubLogin',
        '/api/github/logout' => 'githubLogout',
        '/api/github/device/start' => 'githubDeviceStart',
        '/api/github/device/poll' => 'githubDevicePoll',
        '/api/github/device/cancel' => 'githubDeviceCancel',
    ];

    /**
     * Làm gì: Nhận yêu cầu xem tài khoản GitHub đang đăng nhập.
     */
    public function githubStatus(): array
    {
        $this->context->request->requireMethod('GET');

        return ['github' => $this->context->githubAuth()->status()];
    }

    /**
     * Làm gì: Nhận yêu cầu đăng nhập GitHub bằng mã truy cập.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng đăng nhập GitHub bằng mã truy cập.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubLogin(): array
    {
        $this->context->request->requireMethod('POST');
        $token = $this->context->request->bodyString('token') ?? '';
        $syncIdentity = $this->context->request->bodyBool('syncIdentity');
        $identity = $syncIdentity ? new ConfigureGitIdentity($this->context->runner) : null;

        return ['github' => $this->context->githubAuth()->login($token, $syncIdentity, $identity)];
    }

    /**
     * Làm gì: Nhận yêu cầu đăng xuất GitHub.
     */
    public function githubLogout(): array
    {
        $this->context->request->requireMethod('POST');

        return ['github' => $this->context->githubAuth()->logout()];
    }

    /**
     * Làm gì: Nhận yêu cầu bắt đầu đăng nhập GitHub bằng trình duyệt.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng bắt đầu đăng nhập GitHub bằng trình duyệt.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubDeviceStart(): array
    {
        $this->context->request->requireMethod('POST');
        $clientId = $this->context->request->bodyString('clientId');
        $syncIdentity = $this->context->request->bodyBool('syncIdentity');

        return ['device' => $this->context->githubAuth()->startDeviceLogin($clientId, $syncIdentity)];
    }

    /**
     * Làm gì: Nhận yêu cầu kiểm tra người dùng đã xác nhận đăng nhập GitHub chưa.
     */
    public function githubDevicePoll(): array
    {
        $this->context->request->requireMethod('POST');

        return $this->context->githubAuth()->pollDeviceLogin(new ConfigureGitIdentity($this->context->runner));
    }

    /**
     * Làm gì: Nhận yêu cầu hủy lần đăng nhập GitHub đang chờ.
     */
    public function githubDeviceCancel(): array
    {
        $this->context->request->requireMethod('POST');

        return $this->context->githubAuth()->cancelDeviceLogin();
    }
}
