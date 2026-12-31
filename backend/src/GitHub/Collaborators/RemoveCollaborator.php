<?php
/**
 * Làm gì: Gỡ một người khỏi kho GitHub sau khi kiểm tra quyền và tránh gỡ chủ kho.
 * Dùng đến:
 * - backend/src/GitHub/Collaborators/CollaboratorRepository.php: đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
 * - backend/src/GitHub/Collaborators/CollaboratorInput.php: kiểm tra tên tài khoản và người được chọn trước khi thay đổi quyền cộng tác.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class RemoveCollaborator
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để gỡ một người khỏi kho GitHub sau khi kiểm tra quyền và tránh gỡ chủ kho.
     */
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}

    /**
     * Làm gì: Gỡ một người khỏi kho GitHub sau khi kiểm tra quyền và tránh gỡ chủ kho.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Gỡ một người khỏi kho GitHub sau khi kiểm tra quyền và tránh gỡ chủ kho.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Collaborators/CollaboratorInput.php: kiểm tra tên tài khoản và người được chọn trước khi thay đổi quyền cộng tác.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Collaborators/CollaboratorRepository.php: đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
     */
    public function run(string $owner, string $repo, string $username): array
    {
        $login = CollaboratorInput::login($username);
        $scope = $this->repository->open($owner, $repo, true);
        CollaboratorInput::target($scope, $login);
        // Đối chiếu trong danh sách thành viên hiện tại để đảm bảo chỉ gỡ người thực sự còn trong repo và lấy đúng dạng viết hoa/thường từ GitHub.
        foreach ($this->repository->members($scope) as $member) if (is_string($member['login'] ?? null) && strcasecmp($member['login'], $login) === 0) {
            $this->repository->access->write($scope, 'collaborators/' . rawurlencode($member['login']), 'DELETE');
            return ['login' => $member['login']];
        }
        throw new GitHubException('Tài khoản không còn trong danh sách Collaborators. Hãy tải lại danh sách.', 404);
    }
}
