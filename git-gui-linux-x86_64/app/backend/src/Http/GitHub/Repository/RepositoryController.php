<?php
/**
 * Làm gì: Nhận yêu cầu xem kho GitHub và đọc một tệp trong kho đó.
 * Dùng đến:
 * - backend/src/GitHub/Repository/ReadGitHubRepository.php: chuyển việc xem kho, đọc tệp, tải tệp nén và tải kho về máy cho đúng phần xử lý.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Repository;

use App\GitHub\Repository\ReadGitHubRepository;
use App\Http\EndpointController;

final class RepositoryController extends EndpointController
{
    public const ROUTES = [
        '/api/github/repo' => 'githubRepo',
        '/api/github/file' => 'githubFile',
    ];

    /**
     * Làm gì: Nhận yêu cầu xem tổng quan kho GitHub và thư mục đang chọn.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem tổng quan kho GitHub và thư mục đang chọn.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Repository/ReadGitHubRepository.php: chuyển việc xem kho, đọc tệp, tải tệp nén và tải kho về máy cho đúng phần xử lý.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubRepo(): array
    {
        $this->context->request->requireMethod('GET');
        $reader = $this->context->githubRepoReader ?? new ReadGitHubRepository();

        return $reader->readOverview(
            $this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '',
            $this->context->request->query('ref'),
            $this->context->request->query('path') ?? '',
        );
    }

    /**
     * Làm gì: Nhận yêu cầu đọc một tệp trong kho GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng đọc một tệp trong kho GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Repository/ReadGitHubRepository.php: chuyển việc xem kho, đọc tệp, tải tệp nén và tải kho về máy cho đúng phần xử lý.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubFile(): array
    {
        $this->context->request->requireMethod('GET');
        $reader = $this->context->githubRepoReader ?? new ReadGitHubRepository();

        return ['file' => $reader->readFile(
            $this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '',
            $this->context->request->query('path') ?? '',
            $this->context->request->query('ref'),
        )];
    }
}
