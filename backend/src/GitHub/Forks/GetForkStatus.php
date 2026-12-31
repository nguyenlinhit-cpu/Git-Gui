<?php
/**
 * Làm gì: Kiểm tra kho được sao chép và nhánh mặc định đã sẵn sàng mở hay chưa.
 * Dùng đến:
 * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
 * - backend/src/GitHub/Forks/ForkInput.php: kiểm tra tên tài khoản, tên kho mới và phần mô tả khi tạo bản sao kho.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class GetForkStatus
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để kiểm tra kho được sao chép và nhánh mặc định đã sẵn sàng mở hay chưa.
     */
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    /**
     * Làm gì: Kiểm tra kho được sao chép và nhánh mặc định đã sẵn sàng mở hay chưa.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Kiểm tra kho được sao chép và nhánh mặc định đã sẵn sàng mở hay chưa.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Forks/ForkInput.php: kiểm tra tên tài khoản, tên kho mới và phần mô tả khi tạo bản sao kho.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
     */
    public function run(string $owner, string $repo, string $destination, string $name, int $id): array
    {
        $destination = ForkInput::login($destination);
        $name = ForkInput::name($name);
        if ($id < 1) throw new GitHubException('ID fork không hợp lệ.', 400);
        $scope = $this->repository->open($owner, $repo);
        // Nếu GitHub chưa kịp tạo xong trang repository đích (404), báo chưa sẵn sàng để frontend tiếp tục chờ.
        $raw = $this->repository->find($scope, $destination, $name);
        if ($raw === null) return ['ready' => false];
        $target = $this->repository->target($raw, $scope, $destination, $name);
        // Đảm bảo ID repository đích khớp tuyệt đối với ID fork vừa tạo, tránh mở nhầm repo khác nếu có thay đổi bất ngờ.
        if ($target['id'] !== $id) throw new GitHubException('Repository đích đã thay đổi. Không mở repo không khớp fork vừa tạo.', 409);
        return ['ready' => $this->repository->ready($scope, $target), 'repository' => $target];
    }
}
