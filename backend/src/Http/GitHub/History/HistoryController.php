<?php
/**
 * Làm gì: Nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
 * Dùng đến:
 * - backend/src/GitHub/History/ListCommits.php: đọc lịch sử GitHub theo trang, giữ đúng nhánh và bộ lọc đã chọn.
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/History/GetHistoryOptions.php: lấy danh sách nhánh và người tạo bản lưu để lọc lịch sử GitHub.
 * - backend/src/GitHub/History/GetCommit.php: đọc nội dung, tệp thay đổi và thông tin chi tiết của một bản lưu GitHub.
 * - backend/src/GitHub/History/GetCommitChecks.php: đọc kết quả kiểm tra tự động của bản lưu GitHub và báo rõ khi thiếu quyền xem.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\History;

use App\Http\EndpointController;

final class HistoryController extends EndpointController
{
    public const ROUTES = [
        '/api/github/history-options' => 'githubHistoryOptions',
        '/api/github/commit' => 'githubCommit',
        '/api/github/commit-checks' => 'githubCommitChecks',
        '/api/github/commits' => 'githubCommits',
    ];

    /**
     * Làm gì: Nhận yêu cầu xem lịch sử bản lưu trên GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem lịch sử bản lưu trên GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/History/ListCommits.php: đọc lịch sử GitHub theo trang, giữ đúng nhánh và bộ lọc đã chọn.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCommits(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\History\ListCommits($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', $this->context->request->query('ref') ?? '',
            $this->context->request->query('path') ?? '', $this->context->request->queryIntOrNull('page') ?? 1,
            ['author' => $this->context->request->query('author') ?? '', 'since' => $this->context->request->query('since') ?? '', 'until' => $this->context->request->query('until') ?? '']);
    }

    /**
     * Làm gì: Nhận yêu cầu xem các lựa chọn lọc lịch sử GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem các lựa chọn lọc lịch sử GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/History/GetHistoryOptions.php: lấy danh sách nhánh và người tạo bản lưu để lọc lịch sử GitHub.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubHistoryOptions(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\History\GetHistoryOptions($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    /**
     * Làm gì: Nhận yêu cầu xem chi tiết một bản lưu GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem chi tiết một bản lưu GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/History/GetCommit.php: đọc nội dung, tệp thay đổi và thông tin chi tiết của một bản lưu GitHub.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCommit(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\History\GetCommit($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', $this->context->request->query('sha') ?? '', $this->context->request->queryIntOrNull('page') ?? 1);
    }

    /**
     * Làm gì: Nhận yêu cầu xem kết quả kiểm tra tự động của bản lưu GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem kết quả kiểm tra tự động của bản lưu GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/History/GetCommitChecks.php: đọc kết quả kiểm tra tự động của bản lưu GitHub và báo rõ khi thiếu quyền xem.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCommitChecks(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\History\GetCommitChecks($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', $this->context->request->query('sha') ?? '');
    }
}
