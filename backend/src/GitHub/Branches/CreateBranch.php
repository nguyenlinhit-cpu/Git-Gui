<?php
/**
 * Làm gì: Tạo nhánh GitHub mới từ bản lưu đầu của nhánh nguồn.
 * Dùng đến:
 * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Branches;

final class CreateBranch
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo nhánh GitHub mới từ bản lưu đầu của nhánh nguồn.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Làm gì: Tạo nhánh GitHub mới từ bản lưu đầu của nhánh nguồn.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tạo nhánh GitHub mới từ bản lưu đầu của nhánh nguồn.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     */
    public function run(string $owner, string $repo, string $name, string $source): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        // Lấy thông tin nhánh nguồn để biết chính xác mã commit SHA mà nhánh mới sẽ trỏ tới.
        $branch = $this->repository->branch($scope, $source);
        // Tạo Git reference mới dưới dạng refs/heads/<tên_nhánh> trên GitHub.
        $this->repository->write($scope, 'git/refs', 'POST', ['ref' => 'refs/heads/' . $name, 'sha' => $branch['commit']['sha']]);
        return ['name' => $name];
    }
}
