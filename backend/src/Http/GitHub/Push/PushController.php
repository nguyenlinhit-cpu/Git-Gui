<?php
/**
 * Làm gì: Nhận yêu cầu xem trước và gửi các tệp đã lưu từ máy lên GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Push/ResolveGitHubPushTarget.php: chọn đúng kho nhận thay đổi trên GitHub và chuẩn bị quyền gửi cần thiết.
 * - backend/src/Git/Push/ReadPushPreview.php: so sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
 * - backend/src/Git/Push/PushSelectedFiles.php: gửi đúng những tệp người dùng chọn từ bản lưu trên máy lên nhánh đích.
 * - backend/src/Git/Push/PushCommits.php: gửi các bản lưu lên nhánh đích mà không ghi đè lịch sử mới của người khác.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Push;

use App\Http\EndpointController;

final class PushController extends EndpointController
{
    public const ROUTES = [
        '/api/github/push-status' => 'githubPushStatus',
        '/api/github/push-preview' => 'githubPushPreview',
        '/api/github/push' => 'githubPush',
    ];

    /**
     * Làm gì: Nhận yêu cầu kiểm tra khả năng gửi thay đổi lên GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng kiểm tra khả năng gửi thay đổi lên GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Push/ResolveGitHubPushTarget.php: chọn đúng kho nhận thay đổi trên GitHub và chuẩn bị quyền gửi cần thiết.
     * - backend/src/Git/Push/ReadPushPreview.php: so sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubPushStatus(): array
    {
        $this->context->request->requireMethod('GET');
        $repository = $this->context->repository();
        $target = (new \App\GitHub\Push\ResolveGitHubPushTarget())->run($repository, $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', false);
        return ['preview' => (new \App\Git\Push\ReadPushPreview($repository))->run($target['url'], $target['remote'], $this->context->request->query('branch'), selection: true)];
    }

    /**
     * Làm gì: Nhận yêu cầu xem trước tệp và nhánh sẽ nhận thay đổi.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem trước tệp và nhánh sẽ nhận thay đổi.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Push/ResolveGitHubPushTarget.php: chọn đúng kho nhận thay đổi trên GitHub và chuẩn bị quyền gửi cần thiết.
     * - backend/src/Git/Push/ReadPushPreview.php: so sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubPushPreview(): array
    {
        $this->context->request->requireMethod('POST');
        $repository = $this->context->repository();
        $target = (new \App\GitHub\Push\ResolveGitHubPushTarget())->run($repository, $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', true);
        return ['preview' => (new \App\Git\Push\ReadPushPreview($repository))->run($target['url'], $target['remote'], $this->context->request->bodyString('branch'), true, $target['env'], true)];
    }

    /**
     * Làm gì: Nhận yêu cầu gửi các tệp được chọn lên GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng gửi các tệp được chọn lên GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Push/ResolveGitHubPushTarget.php: chọn đúng kho nhận thay đổi trên GitHub và chuẩn bị quyền gửi cần thiết.
     * - backend/src/Git/Push/PushSelectedFiles.php: gửi đúng những tệp người dùng chọn từ bản lưu trên máy lên nhánh đích.
     * - backend/src/Git/Push/PushCommits.php: gửi các bản lưu lên nhánh đích mà không ghi đè lịch sử mới của người khác.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubPush(): array
    {
        $this->context->request->requireMethod('POST');
        $repository = $this->context->repository();
        $target = (new \App\GitHub\Push\ResolveGitHubPushTarget())->run($repository, $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', true);
        // Nếu người dùng gửi danh sách 'files' thì chuyển sang chế độ chỉ đẩy các tệp được chọn.
        if (array_key_exists('files', $this->context->request->json())) {
            return ['push' => (new \App\Git\Push\PushSelectedFiles($repository))->run($target['url'], $target['remote'],
                $this->context->request->bodyString('branch') ?? '', $this->context->request->bodyString('head') ?? '', $this->context->request->bodyString('target') ?? '',
                $this->context->request->bodyStringList('files'), $this->context->request->bodyString('message') ?? '', $target['env'])];
        }
        return ['push' => (new \App\Git\Push\PushCommits($repository))->run($target['url'], $target['remote'],
            $this->context->request->bodyString('branch') ?? '', $this->context->request->bodyString('head') ?? '', $this->context->request->bodyString('target') ?? '', $target['env'], $this->context->request->bodyString('message'))];
    }
}
