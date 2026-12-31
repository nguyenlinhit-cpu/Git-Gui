<?php
/**
 * Làm gì: Sửa tên, màu hoặc mô tả của nhãn GitHub đang có.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class UpdateLabel
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để sửa tên, màu hoặc mô tả của nhãn GitHub đang có.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Sửa tên, màu hoặc mô tả của nhãn GitHub đang có.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Sửa tên, màu hoặc mô tả của nhãn GitHub đang có.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function run(string $owner, string $repo, string $original, string $name, string $color, string $description, bool $archived): array
    {
        LabelInput::name($original);
        $payload = LabelInput::payload($name, $color, $description);
        // API PATCH /labels/{name} của GitHub dùng khóa 'new_name' thay vì 'name' để đổi tên nhãn
        $payload['new_name'] = $payload['name'];
        unset($payload['name']);
        $payload['archived'] = $archived;
        // Tham số thứ 3 = true đảm bảo người dùng có quyền ghi và kho chưa bị archived
        $scope = $this->access->open($owner, $repo, true);
        return LabelInput::normalize($this->access->write($scope, 'labels/' . rawurlencode($original), 'PATCH', $payload)['data']);
    }
}
