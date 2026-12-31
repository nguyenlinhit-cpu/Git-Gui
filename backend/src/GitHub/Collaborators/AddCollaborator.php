<?php
/**
 * Làm gì: Thêm hoặc mời một tài khoản cộng tác vào kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Collaborators/CollaboratorRepository.php: đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
 * - backend/src/GitHub/Collaborators/CollaboratorInput.php: kiểm tra tên tài khoản và người được chọn trước khi thay đổi quyền cộng tác.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class AddCollaborator
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để thêm hoặc mời một tài khoản cộng tác vào kho GitHub.
     */
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}

    /**
     * Làm gì: Thêm hoặc mời một tài khoản cộng tác vào kho GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Thêm hoặc mời một tài khoản cộng tác vào kho GitHub.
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
        // Kiểm tra trùng thành viên (so sánh không phân biệt chữ hoa/thường) để tránh ghi đè quyền đang có của họ.
        foreach ($this->repository->members($scope) as $member) if (is_string($member['login'] ?? null) && strcasecmp($member['login'], $login) === 0) throw new GitHubException('Tài khoản này đã có trong danh sách Collaborators. Không thay đổi quyền hiện tại.', 409);
        // Kiểm tra xem tài khoản này đã có lời mời đang chờ chấp nhận hay chưa.
        foreach ($this->repository->invitations($scope) as $invitation) if (is_string($invitation['invitee']['login'] ?? null) && strcasecmp($invitation['invitee']['login'], $login) === 0) throw new GitHubException('Tài khoản này đang có lời mời chờ chấp nhận.', 409);
        // Gửi yêu cầu thêm cộng tác viên với quyền mặc định 'push' (Write) lên GitHub API.
        $result = $this->repository->access->write($scope, 'collaborators/' . rawurlencode($login), 'PUT', ['permission' => 'push']);
        // HTTP 204 nghĩa là tài khoản đã được kích hoạt làm cộng tác viên ngay (không cần bước chờ xác nhận lời mời).
        if ($result['status'] === 204) return ['login' => $login, 'state' => 'active'];
        $data = $result['data'];
        // Khi tạo lời mời mới, GitHub phải trả HTTP 201 kèm ID hợp lệ và đúng username người được mời.
        if ($result['status'] !== 201 || !is_int($data['id'] ?? null) || $data['id'] < 1 || !is_string($data['invitee']['login'] ?? null) || strcasecmp($data['invitee']['login'], $login) !== 0) {
            throw new GitHubException('GitHub đã nhận yêu cầu nhưng phản hồi lời mời không hợp lệ. Hãy tải lại danh sách trước khi thử lại.', 502);
        }
        return ['login' => $data['invitee']['login'], 'state' => 'pending'];
    }
}
