<?php
/**
 * Làm gì: Xóa một nhánh GitHub sau khi kiểm tra quyền và tránh xóa nhánh mặc định.
 * Dùng đến:
 * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class DeleteBranch
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để xóa một nhánh GitHub sau khi kiểm tra quyền và tránh xóa nhánh mặc định.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Làm gì: Xóa một nhánh GitHub sau khi kiểm tra quyền và tránh xóa nhánh mặc định.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Xóa một nhánh GitHub sau khi kiểm tra quyền và tránh xóa nhánh mặc định.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function run(string $owner, string $repo, string $name): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        // Rào chắn 1: Không bao giờ cho phép xóa nhánh mặc định của kho chứa.
        if ($name === ($scope['metadata']['default_branch'] ?? '')) throw new GitHubException('Không thể xóa nhánh mặc định.', 400);
        $branch = $this->repository->branch($scope, $name);
        // Rào chắn 2: Không cho phép xóa nhánh đang bật luật bảo vệ (Branch Protection).
        if (!empty($branch['protected'])) throw new GitHubException('Không thể xóa nhánh đang được bảo vệ.', 403);
        // Gửi lệnh xóa tham chiếu nhánh trên GitHub (rawurlencode giúp xử lý an toàn tên nhánh có dấu '/').
        $this->repository->write($scope, 'git/refs/heads/' . rawurlencode($name), 'DELETE');
        return ['name' => $name, 'defaultBranch' => $scope['metadata']['default_branch'] ?? ''];
    }
}
