<?php
/**
 * Làm gì: Lấy danh sách nhánh cùng quyền thao tác để hiển thị trên giao diện.
 * Dùng đến:
 * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class ListBranches
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để lấy danh sách nhánh cùng quyền thao tác để hiển thị trên giao diện.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Làm gì: Lấy danh sách nhánh cùng quyền thao tác để hiển thị trên giao diện.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Lấy danh sách nhánh cùng quyền thao tác để hiển thị trên giao diện.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $branches = [];
        // Lặp qua từng trang kết quả (mỗi trang tối đa 100 nhánh) cho đến khi lấy hết toàn bộ nhánh của kho chứa.
        for ($page = 1; ; $page++) {
            $items = $this->repository->get($scope, 'branches?per_page=100&page=' . $page);
            // Đảm bảo dữ liệu trả về là một danh sách tuần tự (array list), tránh lỗi khi API trả về cấu trúc lạ.
            if (!array_is_list($items)) throw new GitHubException('Danh sách nhánh GitHub không hợp lệ.', 502);
            foreach ($items as $item) {
                // Kiểm tra từng nhánh phải có đủ tên nhánh và mã commit SHA trước khi đưa vào kết quả.
                if (!is_array($item) || !is_string($item['name'] ?? null) || !is_string($item['commit']['sha'] ?? null)) {
                    throw new GitHubException('Danh sách nhánh thiếu tên hoặc commit.', 502);
                }
                $branches[] = ['name' => $item['name'], 'sha' => $item['commit']['sha'], 'protected' => !empty($item['protected'])];
            }
            // Nếu trang hiện tại có ít hơn 100 mục nghĩa là đã đến trang cuối cùng, thoát vòng lặp.
            if (count($items) < 100) break;
        }
        return ['branches' => $branches, 'defaultBranch' => $scope['metadata']['default_branch'] ?? '',
            'canWrite' => $scope['canWrite'], 'canAdmin' => !empty($scope['metadata']['permissions']['admin'])];
    }
}
