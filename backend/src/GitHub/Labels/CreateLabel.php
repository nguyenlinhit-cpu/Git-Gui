<?php
/**
 * Làm gì: Tạo nhãn mới để phân loại công việc trong kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class CreateLabel
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo nhãn mới để phân loại công việc trong kho GitHub.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Tạo nhãn mới để phân loại công việc trong kho GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tạo nhãn mới để phân loại công việc trong kho GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function run(string $owner, string $repo, string $name, string $color, string $description): array
    {
        $payload = LabelInput::payload($name, $color, $description);
        // Tham số thứ 3 = true yêu cầu người dùng phải có quyền ghi (push/write) và kho chưa bị archived
        $scope = $this->access->open($owner, $repo, true);
        return LabelInput::normalize($this->access->write($scope, 'labels', 'POST', $payload)['data']);
    }
}
