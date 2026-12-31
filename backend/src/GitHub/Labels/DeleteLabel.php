<?php
/**
 * Làm gì: Xóa một nhãn khỏi kho GitHub sau khi kiểm tra quyền ghi.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class DeleteLabel
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để xóa một nhãn khỏi kho GitHub sau khi kiểm tra quyền ghi.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Xóa một nhãn khỏi kho GitHub sau khi kiểm tra quyền ghi.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Xóa một nhãn khỏi kho GitHub sau khi kiểm tra quyền ghi.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function run(string $owner, string $repo, string $name): array
    {
        LabelInput::name($name);
        // Bắt buộc có quyền ghi vào kho trước khi gửi lệnh xóa nhãn
        $scope = $this->access->open($owner, $repo, true);
        // Dùng rawurlencode để tên nhãn chứa khoảng trắng hoặc ký tự đặc biệt (như "good first issue") không làm hỏng URL
        $this->access->write($scope, 'labels/' . rawurlencode($name), 'DELETE');
        return ['name' => $name];
    }
}
