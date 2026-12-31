<?php
/**
 * Làm gì: Nhận yêu cầu xem, tạo hoặc sửa các việc cần giải quyết trên GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Issues/ListIssues.php: lọc và liệt kê các việc cần giải quyết trong kho GitHub.
 * - backend/src/GitHub/Issues/GetIssue.php: đọc chi tiết một việc cần giải quyết trên GitHub cùng quyền thao tác của người xem.
 * - backend/src/GitHub/Issues/GetIssueOptions.php: lấy nhãn, người được giao và loại công việc có thể chọn trong kho GitHub.
 * - backend/src/GitHub/Issues/CreateIssue.php: tạo một việc cần giải quyết trên GitHub với nội dung và các lựa chọn hợp lệ.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/GitHub/Issues/UpdateIssue.php: sửa nội dung, người được giao, nhãn hoặc trạng thái của một việc trên GitHub.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Issues;

use App\Http\EndpointController;
use App\Http\HttpException;

final class IssuesController extends EndpointController
{
    public const ROUTES = [
        '/api/github/issues' => 'githubIssues',
        '/api/github/issue' => 'githubIssue',
        '/api/github/issues/options' => 'githubIssueOptions',
        '/api/github/issues/create' => 'githubCreateIssue',
        '/api/github/issues/update' => 'githubUpdateIssue',
    ];

    /**
     * Làm gì: Chuẩn bị nơi đọc và sửa công việc trong kho GitHub.
     */
    private function issueRepository(): \App\GitHub\Issues\IssueRepository
    {
        return new \App\GitHub\Issues\IssueRepository($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    /**
     * Làm gì: Nhận yêu cầu tìm và liệt kê các việc cần giải quyết trên GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tìm và liệt kê các việc cần giải quyết trên GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Issues/ListIssues.php: lọc và liệt kê các việc cần giải quyết trong kho GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubIssues(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Issues\ListIssues($this->issueRepository()))->run($this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '', $this->context->request->query('state') ?? 'open', $this->context->request->query('q') ?? '',
            $this->context->request->query('label') ?? '', $this->context->request->queryIntOrNull('page') ?? 1,
            ['author' => $this->context->request->query('author') ?? '', 'assignee' => $this->context->request->query('assignee') ?? '',
                'type' => $this->context->request->query('type') ?? '', 'sort' => $this->context->request->query('sort') ?? 'created-desc']);
    }

    /**
     * Làm gì: Nhận yêu cầu xem chi tiết một việc trên GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem chi tiết một việc trên GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Issues/GetIssue.php: đọc chi tiết một việc cần giải quyết trên GitHub cùng quyền thao tác của người xem.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubIssue(): array
    {
        $this->context->request->requireMethod('GET');
        return ['issue' => (new \App\GitHub\Issues\GetIssue($this->issueRepository()))->run($this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '', $this->context->request->queryIntOrNull('number') ?? 0)];
    }

    /**
     * Làm gì: Nhận yêu cầu xem các lựa chọn khi tạo hoặc sửa công việc.
     */
    public function githubIssueOptions(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Issues\GetIssueOptions($this->issueRepository()))->run($this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    /**
     * Làm gì: Nhận yêu cầu tạo việc cần giải quyết trên GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tạo việc cần giải quyết trên GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Issues/CreateIssue.php: tạo một việc cần giải quyết trên GitHub với nội dung và các lựa chọn hợp lệ.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCreateIssue(): array
    {
        $this->context->request->requireMethod('POST');
        return ['issue' => (new \App\GitHub\Issues\CreateIssue($this->issueRepository()))->run($this->context->request->bodyString('owner') ?? '',
            $this->context->request->bodyString('repo') ?? '', $this->context->request->json())];
    }

    /**
     * Làm gì: Nhận yêu cầu sửa nội dung hoặc trạng thái công việc.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng sửa nội dung hoặc trạng thái công việc.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/GitHub/Issues/UpdateIssue.php: sửa nội dung, người được giao, nhãn hoặc trạng thái của một việc trên GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubUpdateIssue(): array
    {
        $this->context->request->requireMethod('POST');
        $number = $this->context->request->json()['number'] ?? null;
        if (!is_int($number) || $number < 1) throw new HttpException('Số issue phải là số nguyên dương.');
        return ['issue' => (new \App\GitHub\Issues\UpdateIssue($this->issueRepository()))->run($this->context->request->bodyString('owner') ?? '',
            $this->context->request->bodyString('repo') ?? '', $number, $this->context->request->json())];
    }
}
