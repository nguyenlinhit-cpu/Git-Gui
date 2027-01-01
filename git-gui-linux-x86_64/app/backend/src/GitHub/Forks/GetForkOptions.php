<?php
/**
 * Làm gì: Tìm các tài khoản hoặc tổ chức có thể nhận bản sao kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
 */


declare(strict_types=1);


namespace App\GitHub\Forks;

final class GetForkOptions
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tìm các tài khoản hoặc tổ chức có thể nhận bản sao kho GitHub.
     */
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    /**
     * Làm gì: Tìm các tài khoản hoặc tổ chức có thể nhận bản sao kho GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tìm các tài khoản hoặc tổ chức có thể nhận bản sao kho GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $source = $scope['metadata'];
        // Gộp danh sách tài khoản/tổ chức đích (owners, warning) với thông tin repo nguồn để frontend điền sẵn vào hộp thoại Fork.
        return $this->repository->destinations($scope) + ['source' => ['owner' => $scope['sourceOwner'], 'name' => $source['name'] ?? $repo,
            'description' => is_string($source['description'] ?? null) ? $source['description'] : '', 'private' => !empty($source['private']),
            'defaultBranch' => is_string($source['default_branch'] ?? null) ? $source['default_branch'] : 'main']];
    }
}
