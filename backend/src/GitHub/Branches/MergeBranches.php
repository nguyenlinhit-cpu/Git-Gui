<?php
/**
 * Làm gì: Gộp thay đổi từ nhánh nguồn vào nhánh đích trên GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class MergeBranches
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để gộp thay đổi từ nhánh nguồn vào nhánh đích trên GitHub.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Làm gì: Gộp thay đổi từ nhánh nguồn vào nhánh đích trên GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Gộp thay đổi từ nhánh nguồn vào nhánh đích trên GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function run(string $owner, string $repo, string $source, string $target): array
    {
        BranchRepository::validateName($source);
        BranchRepository::validateName($target);
        // Không thể tự gộp một nhánh vào chính nó.
        if ($source === $target) throw new GitHubException('Chọn hai nhánh khác nhau để gộp.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        // Lấy thông tin nhánh nguồn (để chốt đúng commit SHA) và xác nhận nhánh đích thực sự tồn tại.
        $head = $this->repository->branch($scope, $source);
        $this->repository->branch($scope, $target);
        // Gửi lệnh gộp lên GitHub bằng SHA của nhánh nguồn để đảm bảo gộp đúng phiên bản đã kiểm tra.
        $result = $this->repository->write($scope, 'merges', 'POST', ['base' => $target, 'head' => $head['commit']['sha']]);
        // HTTP 204 từ GitHub nghĩa là nhánh đích đã chứa sẵn mọi commit của nhánh nguồn (nothing to merge).
        return ['source' => $source, 'target' => $target, 'merged' => $result['status'] !== 204];
    }
}
