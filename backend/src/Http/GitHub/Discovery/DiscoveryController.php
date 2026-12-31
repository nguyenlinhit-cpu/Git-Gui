<?php
/**
 * Làm gì: Nhận yêu cầu tìm kho, tìm tài khoản và xem trang cá nhân GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Discovery/SearchGitHub.php: tìm kho hoặc tài khoản GitHub để đưa ra gợi ý phù hợp với nội dung đang nhập.
 * - backend/src/GitHub/Discovery/DiscoveryRepository.php: đọc dữ liệu tìm kiếm và trang cá nhân từ GitHub bằng tài khoản đang dùng.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/GitHub/Discovery/GetProfile.php: đọc thông tin tài khoản GitHub cùng danh sách kho công khai của tài khoản đó.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Discovery;

use App\Http\EndpointController;
use App\Http\HttpException;

final class DiscoveryController extends EndpointController
{
    public const ROUTES = [
        '/api/github/discover' => 'githubDiscover',
        '/api/github/profile' => 'githubProfile',
    ];

    /**
     * Làm gì: Nhận yêu cầu tìm kho hoặc tài khoản trên GitHub.
     */
    public function githubDiscover(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Discovery\SearchGitHub($this->context->githubDiscovery ?? new \App\GitHub\Discovery\DiscoveryRepository()))->run($this->context->request->query('q') ?? '');
    }

    /**
     * Làm gì: Nhận yêu cầu xem trang cá nhân và các kho công khai GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem trang cá nhân và các kho công khai GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/GitHub/Discovery/GetProfile.php: đọc thông tin tài khoản GitHub cùng danh sách kho công khai của tài khoản đó.
     * - backend/src/GitHub/Discovery/DiscoveryRepository.php: đọc dữ liệu tìm kiếm và trang cá nhân từ GitHub bằng tài khoản đang dùng.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubProfile(): array
    {
        $this->context->request->requireMethod('GET');
        $page = $this->context->request->query('page') ?? '1';
        if (!ctype_digit($page) || strlen($page) > 5) throw new HttpException('Trang danh sách repo không hợp lệ.', 400);
        return (new \App\GitHub\Discovery\GetProfile($this->context->githubDiscovery ?? new \App\GitHub\Discovery\DiscoveryRepository()))->run($this->context->request->query('login') ?? '', (int) $page);
    }
}
