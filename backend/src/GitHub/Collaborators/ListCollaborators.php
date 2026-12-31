<?php
/**
 * Làm gì: Lấy danh sách người cộng tác và lời mời còn chờ trong kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Collaborators/CollaboratorRepository.php: đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Collaborators/CollaboratorInput.php: kiểm tra tên tài khoản và người được chọn trước khi thay đổi quyền cộng tác.
 */


declare(strict_types=1);


namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class ListCollaborators
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để lấy danh sách người cộng tác và lời mời còn chờ trong kho GitHub.
     */
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}

    /**
     * Làm gì: Lấy danh sách người cộng tác và lời mời còn chờ trong kho GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Lấy danh sách người cộng tác và lời mời còn chờ trong kho GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Collaborators/CollaboratorInput.php: kiểm tra tên tài khoản và người được chọn trước khi thay đổi quyền cộng tác.
     * - backend/src/GitHub/Collaborators/CollaboratorRepository.php: đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $members = []; $invitations = [];
        // Duyệt và chuẩn hóa danh sách cộng tác viên hiện tại.
        foreach ($this->repository->members($scope) as $user) {
            if (!is_array($user)) throw new GitHubException('GitHub trả về cộng tác viên không hợp lệ.', 502);
            $member = CollaboratorInput::member($user);
            // Chỉ cho phép hiện nút gỡ nếu repo có quyền ghi và mục tiêu không phải chính mình hoặc chủ sở hữu repo.
            $member['canRemove'] = $scope['canWrite'] && strcasecmp($member['login'], $scope['viewer']) !== 0 && strcasecmp($member['login'], $scope['metadata']['owner']['login'] ?? $scope['owner']) !== 0;
            $members[] = $member;
        }
        // Duyệt và chuẩn hóa danh sách lời mời đang chờ người nhận chấp nhận.
        foreach ($this->repository->invitations($scope) as $invitation) {
            if (!is_int($invitation['id'] ?? null) || $invitation['id'] < 1) throw new GitHubException('GitHub trả về lời mời thiếu ID hợp lệ.', 502);
            $invitee = is_array($invitation['invitee'] ?? null) ? $invitation['invitee'] : [];
            $invitations[] = ['id' => $invitation['id'], 'login' => is_string($invitee['login'] ?? null) ? $invitee['login'] : '',
                'avatarUrl' => is_string($invitee['avatar_url'] ?? null) ? $invitee['avatar_url'] : '',
                'role' => is_string($invitation['permissions'] ?? null) ? $invitation['permissions'] : 'Unknown'];
        }
        return ['members' => $members, 'invitations' => $invitations, 'canManage' => $scope['canWrite'], 'archived' => !empty($scope['metadata']['archived'])];
    }
}
