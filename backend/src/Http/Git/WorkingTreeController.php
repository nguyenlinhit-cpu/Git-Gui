<?php
/**
 * Làm gì: Nhận yêu cầu xem thay đổi, chọn tệp và tạo bản lưu bằng Git.
 * Dùng đến:
 * - backend/src/Git/WorkingTree/ReadWorkingTreeStatus.php: đọc các tệp mới, tệp thay đổi và tệp đang có xung đột trong kho Git.
 * - backend/src/Git/WorkingTree/StageChanges.php: đưa những thay đổi được chọn vào danh sách chuẩn bị tạo bản lưu Git.
 * - backend/src/Git/Commit/CreateCommit.php: tạo một bản lưu Git từ những thay đổi người dùng đã chọn.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\Git;

use App\Git\Commit\CreateCommit;
use App\Git\WorkingTree\ReadWorkingTreeStatus;
use App\Git\WorkingTree\StageChanges;
use App\Http\EndpointController;

final class WorkingTreeController extends EndpointController
{
    public const ROUTES = [
        '/api/status' => 'status',
        '/api/add' => 'add',
        '/api/commit' => 'commit',
    ];

    /**
     * Làm gì: Nhận yêu cầu xem các tệp đang thay đổi.
     */
    public function status(): array
    {
        $this->context->request->requireMethod('GET');

        return ['status' => (new ReadWorkingTreeStatus($this->context->repository()))->run()->toArray()];
    }

    /**
     * Làm gì: Nhận yêu cầu chọn thay đổi để chuẩn bị tạo bản lưu.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng chọn thay đổi để chuẩn bị tạo bản lưu.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Git/WorkingTree/StageChanges.php: đưa những thay đổi được chọn vào danh sách chuẩn bị tạo bản lưu Git.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function add(): array
    {
        $this->context->request->requireMethod('POST');

        return ['add' => (new StageChanges($this->context->repository()))->run(
            $this->context->request->bodyStringList('paths'),
            $this->context->request->bodyBool('all'),
            $this->context->request->bodyBool('update'),
        )];
    }

    /**
     * Làm gì: Nhận yêu cầu tạo bản lưu Git mới.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tạo bản lưu Git mới.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Git/Commit/CreateCommit.php: tạo một bản lưu Git từ những thay đổi người dùng đã chọn.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function commit(): array
    {
        $this->context->request->requireMethod('POST');

        return ['commit' => (new CreateCommit($this->context->repository()))->run(
            $this->context->request->bodyString('message') ?? '',
            $this->context->request->bodyBool('amend'),
            $this->context->request->bodyBool('allowEmpty'),
            $this->context->request->bodyBool('all'),
        )->toArray()];
    }
}
