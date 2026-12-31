<?php
/**
 * Làm gì: Hủy lời mời cộng tác chưa được chấp nhận trong kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Collaborators/CollaboratorRepository.php: đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class CancelCollaboratorInvitation
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để hủy lời mời cộng tác chưa được chấp nhận trong kho GitHub.
     */
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}

    /**
     * Làm gì: Hủy lời mời cộng tác chưa được chấp nhận trong kho GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Hủy lời mời cộng tác chưa được chấp nhận trong kho GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Collaborators/CollaboratorRepository.php: đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
     */
    public function run(string $owner, string $repo, int $id): array
    {
        // Chặn ID không phải số nguyên dương trước khi gọi mạng.
        if ($id < 1) throw new GitHubException('ID lời mời không hợp lệ.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        // Đối chiếu trong danh sách lời mời thực tế của repo để tránh hủy nhầm ID không tồn tại hoặc đã hết hiệu lực.
        foreach ($this->repository->invitations($scope) as $invitation) if (($invitation['id'] ?? null) === $id) {
            $this->repository->access->write($scope, 'invitations/' . $id, 'DELETE');
            return ['id' => $id];
        }
        throw new GitHubException('Lời mời không còn hiệu lực trong repository này. Hãy tải lại danh sách.', 409);
    }
}
