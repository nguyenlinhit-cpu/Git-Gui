<?php
/**
 * Làm gì: Chọn một nhánh đang có làm nhánh mặc định của kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class SetDefaultBranch
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để chọn một nhánh đang có làm nhánh mặc định của kho GitHub.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Làm gì: Chọn một nhánh đang có làm nhánh mặc định của kho GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Chọn một nhánh đang có làm nhánh mặc định của kho GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function run(string $owner, string $repo, string $name): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        // Chỉ người có quyền quản trị (admin) của repository mới được phép thay đổi nhánh mặc định.
        if (empty($scope['metadata']['permissions']['admin'])) {
            throw new GitHubException('Cần quyền quản trị repository để đổi nhánh mặc định.', 403);
        }
        // Xác minh nhánh mục tiêu thực sự tồn tại trên GitHub trước khi chuyển đổi.
        $this->repository->branch($scope, $name);
        $previous = $scope['metadata']['default_branch'] ?? '';
        // Chỉ gửi lệnh PATCH cập nhật lên GitHub nếu nhánh được chọn khác với nhánh mặc định hiện tại (chuỗi rỗng '' tương ứng endpoint gốc của repo).
        if ($previous !== $name) $this->repository->write($scope, '', 'PATCH', ['default_branch' => $name]);
        return ['name' => $name, 'previousDefault' => $previous, 'changed' => $previous !== $name];
    }
}
