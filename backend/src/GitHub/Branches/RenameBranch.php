<?php
/**
 * Làm gì: Đổi tên một nhánh GitHub sau khi kiểm tra quyền và tên mới.
 * Dùng đến:
 * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class RenameBranch
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đổi tên một nhánh GitHub sau khi kiểm tra quyền và tên mới.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Làm gì: Đổi tên một nhánh GitHub sau khi kiểm tra quyền và tên mới.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Đổi tên một nhánh GitHub sau khi kiểm tra quyền và tên mới.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function run(string $owner, string $repo, string $name, string $newName): array
    {
        BranchRepository::validateName($name);
        BranchRepository::validateName($newName);
        // Không gửi yêu cầu vô ích nếu người dùng nhập lại đúng tên nhánh đang có.
        if ($name === $newName) throw new GitHubException('Tên mới phải khác tên nhánh hiện tại.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        $branch = $this->repository->branch($scope, $name);
        // Nếu đổi tên nhánh mặc định hoặc nhánh đang được bảo vệ thì bắt buộc tài khoản phải có quyền quản trị (admin).
        if (($name === ($scope['metadata']['default_branch'] ?? '') || !empty($branch['protected'])) && empty($scope['metadata']['permissions']['admin'])) {
            throw new GitHubException('Cần quyền quản trị để đổi tên nhánh mặc định hoặc nhánh được bảo vệ.', 403);
        }
        $this->repository->write($scope, 'branches/' . rawurlencode($name) . '/rename', 'POST', ['new_name' => $newName]);
        return ['oldName' => $name, 'name' => $newName];
    }
}
