<?php
/**
 * Làm gì: Đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class CollaboratorRepository
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc thành viên, lời mời và quyền quản lý cộng tác trong kho GitHub.
     */
    public function __construct(public readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Mở phiên làm việc với kho và bắt buộc xác minh người dùng hiện tại có quyền quản trị (admin).
     * Cách làm:
     * 1. Gọi phần hỗ trợ đang dùng-> để xác thực mã truy cập, tải thông tin đi kèm kho và kiểm tra quyền ghi (nếu write = đúng).
     * 2. Kiểm tra nghiêm ngặt permissions.admin === đúng trong thông tin đi kèm; nếu không phải admin thì dừng và báo lỗi 403.
     * 3. Đưa ra kết quả scope để các bước tiếp theo sử dụng.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function open(string $owner, string $repo, bool $write = false): array
    {
        $scope = $this->access->open($owner, $repo, $write);
        // Quản lý Collaborators trên GitHub bắt buộc phải có quyền admin trên repository.
        if (($scope['metadata']['permissions']['admin'] ?? false) !== true) throw new GitHubException('Cần quyền admin của repository để quản lý Collaborators.', 403);
        return $scope;
    }

    /**
     * Làm gì: Tải toàn bộ danh sách cộng tác viên trực tiếp (direct collaborators) của kho qua mọi trang kết quả.
     * Cách làm:
     * 1. Gọi phần hỗ trợ đang dùng-> với thông tin đưa vào affiliation=direct để chỉ lấy cộng tác viên trực tiếp của kho (tránh lẫn thành viên gián tiếp từ tổ chức ngoài phạm vi quản lý trực tiếp).
     * 2. Duyệt qua từng phần tử để đảm bảo mỗi mục đều là mảng có chứa chuỗi login không rỗng.
     * 3. Đưa ra kết quả danh sách thành viên đã kiểm tra hợp lệ.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function members(array $scope): array
    {
        // Chỉ lấy cộng tác viên gắn trực tiếp vào repo (affiliation=direct) và tự động gom hết tất cả các trang.
        $items = $this->access->all($scope, 'collaborators?affiliation=direct');
        // Xác minh từng mục trả về từ GitHub đều có username (login) hợp lệ.
        foreach ($items as $item) if (!is_array($item) || !is_string($item['login'] ?? null) || $item['login'] === '') throw new GitHubException('GitHub trả về cộng tác viên thiếu username.', 502);
        return $items;
    }

    /**
     * Làm gì: Tải toàn bộ danh sách lời mời cộng tác viên đang chờ chấp nhận của kho qua mọi trang kết quả.
     * Cách làm:
     * 1. Gọi phần hỗ trợ đang dùng-> để lấy đủ mọi lời mời đang chờ qua các trang.
     * 2. Kiểm tra từng lời mời phải có id là số nguyên >= 1.
     * 3. Nếu trường invitee có mặt, đảm bảo nó phải là một mảng thông tin người nhận hợp lệ.
     * 4. Đưa ra kết quả toàn bộ danh sách lời mời đã xác minh.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function invitations(array $scope): array
    {
        $items = $this->access->all($scope, 'invitations');
        foreach ($items as $item) {
            // Đảm bảo mỗi lời mời có mã định danh số nguyên dương hợp lệ (cần dùng nếu sau này hủy lời mời).
            if (!is_array($item) || !is_int($item['id'] ?? null) || $item['id'] < 1) throw new GitHubException('GitHub trả về lời mời thiếu ID hợp lệ.', 502);
            // Nếu có thông tin người được mời (invitee), nó bắt buộc phải là mảng (có thể null/vắng nếu tài khoản bị xóa).
            if (isset($item['invitee']) && !is_array($item['invitee'])) throw new GitHubException('GitHub trả về người nhận lời mời không hợp lệ.', 502);
        }
        return $items;
    }
}
