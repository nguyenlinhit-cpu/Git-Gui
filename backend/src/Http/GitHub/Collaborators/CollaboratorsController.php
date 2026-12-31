<?php
/**
 * Làm gì: Nhận yêu cầu xem và thay đổi người được cộng tác trong kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Collaborators/CollaboratorRepository.php: đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Collaborators/ListCollaborators.php: lấy danh sách người cộng tác và lời mời còn chờ trong kho GitHub.
 * - backend/src/GitHub/Collaborators/AddCollaborator.php: thêm hoặc mời một tài khoản cộng tác vào kho GitHub.
 * - backend/src/GitHub/Collaborators/RemoveCollaborator.php: gỡ một người khỏi kho GitHub sau khi kiểm tra quyền và tránh gỡ chủ kho.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/GitHub/Collaborators/CancelCollaboratorInvitation.php: hủy lời mời cộng tác chưa được chấp nhận trong kho GitHub.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Collaborators;

use App\Http\EndpointController;
use App\Http\HttpException;

final class CollaboratorsController extends EndpointController
{
    public const ROUTES = [
        '/api/github/collaborators' => 'githubCollaborators',
        '/api/github/collaborators/add' => 'githubAddCollaborator',
        '/api/github/collaborators/remove' => 'githubRemoveCollaborator',
        '/api/github/collaborators/invitations/cancel' => 'githubCancelCollaboratorInvitation',
    ];

    /**
     * Làm gì: Chuẩn bị nơi đọc và thay đổi người cộng tác trong kho GitHub.
     */
    private function collaboratorRepository(): \App\GitHub\Collaborators\CollaboratorRepository
    {
        return new \App\GitHub\Collaborators\CollaboratorRepository($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    /**
     * Làm gì: Nhận yêu cầu xem người cộng tác và lời mời đang chờ.
     */
    public function githubCollaborators(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Collaborators\ListCollaborators($this->collaboratorRepository()))->run($this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    /**
     * Làm gì: Nhận yêu cầu mời người cộng tác vào kho GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng mời người cộng tác vào kho GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Collaborators/AddCollaborator.php: thêm hoặc mời một tài khoản cộng tác vào kho GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubAddCollaborator(): array
    {
        $this->context->request->requireMethod('POST');
        return ['collaborator' => (new \App\GitHub\Collaborators\AddCollaborator($this->collaboratorRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('username') ?? '')];
    }

    /**
     * Làm gì: Nhận yêu cầu gỡ người cộng tác khỏi kho GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng gỡ người cộng tác khỏi kho GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Collaborators/RemoveCollaborator.php: gỡ một người khỏi kho GitHub sau khi kiểm tra quyền và tránh gỡ chủ kho.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubRemoveCollaborator(): array
    {
        $this->context->request->requireMethod('POST');
        return (new \App\GitHub\Collaborators\RemoveCollaborator($this->collaboratorRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('username') ?? '');
    }

    /**
     * Làm gì: Nhận yêu cầu hủy lời mời cộng tác.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng hủy lời mời cộng tác.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/GitHub/Collaborators/CancelCollaboratorInvitation.php: hủy lời mời cộng tác chưa được chấp nhận trong kho GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCancelCollaboratorInvitation(): array
    {
        $this->context->request->requireMethod('POST');
        $id = $this->context->request->json()['id'] ?? null;
        if (!is_int($id) || $id < 1) throw new HttpException('ID lời mời phải là số nguyên dương.');
        return (new \App\GitHub\Collaborators\CancelCollaboratorInvitation($this->collaboratorRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $id);
    }
}
