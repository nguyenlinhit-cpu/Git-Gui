<?php
/**
 * Làm gì: Nhận yêu cầu xem trao đổi, đăng bình luận và xem trước bài viết trên GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Issues/Discussion/GetIssueActivity.php: đọc các bình luận và sự kiện của một việc cần giải quyết theo từng trang.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/GitHub/Issues/Discussion/CreateIssueComment.php: đăng bình luận mới khi tài khoản có quyền trao đổi trong việc đang xem.
 * - backend/src/GitHub/Issues/PreviewMarkdown.php: nhờ GitHub dựng bản xem trước cho nội dung bài viết trước khi đăng.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Issues;

use App\Http\EndpointController;
use App\Http\HttpException;

final class DiscussionController extends EndpointController
{
    public const ROUTES = [
        '/api/github/issues/activity' => 'githubIssueActivity',
        '/api/github/issues/comment' => 'githubCreateIssueComment',
        '/api/github/issues/preview' => 'githubIssuePreview',
    ];

    /**
     * Làm gì: Chuẩn bị nơi đọc và sửa công việc trong kho GitHub.
     */
    private function issueRepository(): \App\GitHub\Issues\IssueRepository
    {
        return new \App\GitHub\Issues\IssueRepository($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    /**
     * Làm gì: Nhận yêu cầu xem các trao đổi và sự kiện của công việc.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem các trao đổi và sự kiện của công việc.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Issues/Discussion/GetIssueActivity.php: đọc các bình luận và sự kiện của một việc cần giải quyết theo từng trang.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubIssueActivity(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Issues\Discussion\GetIssueActivity($this->issueRepository()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '',
            $this->context->request->queryIntOrNull('number') ?? 0, $this->context->request->queryIntOrNull('page') ?? 1);
    }

    /**
     * Làm gì: Nhận yêu cầu đăng bình luận vào công việc.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng đăng bình luận vào công việc.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/GitHub/Issues/Discussion/CreateIssueComment.php: đăng bình luận mới khi tài khoản có quyền trao đổi trong việc đang xem.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCreateIssueComment(): array
    {
        $this->context->request->requireMethod('POST');
        $number = $this->context->request->json()['number'] ?? null;
        if (!is_int($number) || $number < 1) throw new HttpException('Số issue phải là số nguyên dương.');
        return ['comment' => (new \App\GitHub\Issues\Discussion\CreateIssueComment($this->issueRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '',
            $number, $this->context->request->bodyString('body') ?? '')];
    }

    /**
     * Làm gì: Nhận yêu cầu xem trước nội dung bài viết.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem trước nội dung bài viết.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Issues/PreviewMarkdown.php: nhờ GitHub dựng bản xem trước cho nội dung bài viết trước khi đăng.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubIssuePreview(): array
    {
        $this->context->request->requireMethod('POST');
        return ['html' => (new \App\GitHub\Issues\PreviewMarkdown($this->issueRepository()))->run($this->context->request->bodyString('owner') ?? '',
            $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('text') ?? '')];
    }
}
