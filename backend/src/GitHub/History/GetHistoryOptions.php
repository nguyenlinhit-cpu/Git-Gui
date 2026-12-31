<?php
/**
 * Làm gì: Lấy danh sách nhánh và người tạo bản lưu để lọc lịch sử GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetHistoryOptions
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để lấy danh sách nhánh và người tạo bản lưu để lọc lịch sử GitHub.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Lấy danh sách nhánh và người tạo bản lưu để lọc lịch sử GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Lấy danh sách nhánh và người tạo bản lưu để lọc lịch sử GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        $result = ['branches' => [], 'authors' => [], 'warnings' => []];
        // Tải tuần tự 2 danh sách: nhánh (branches) và người đóng góp (contributors)
        foreach (['branches' => 'branches', 'authors' => 'contributors'] as $key => $endpoint) {
            try {
                $items = $this->access->all($scope, $endpoint);
                foreach ($items as $item) {
                    // API branches trả về khóa 'name', còn API contributors trả về khóa 'login'
                    $name = $item[$key === 'branches' ? 'name' : 'login'] ?? null;
                    if (!is_string($name) || $name === '') throw new GitHubException('GitHub trả về lựa chọn lịch sử thiếu tên.', 502);
                    $result[$key][] = $name;
                }
            } catch (GitHubException $error) {
                // Lỗi 401 (hết phiên xác thực) không thể bỏ qua nên ném ra ngay
                if ($error->status === 401) throw $error;
                // Lỗi khác chỉ ghi cảnh báo để giao diện vẫn hiển thị danh sách còn lại
                $result['warnings'][] = 'Không tải được ' . $key . ': ' . $error->getMessage();
            }
        }
        return $result;
    }
}
