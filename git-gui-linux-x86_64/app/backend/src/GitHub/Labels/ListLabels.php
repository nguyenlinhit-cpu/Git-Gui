<?php
/**
 * Làm gì: Đọc danh sách nhãn và quyền sửa nhãn trong kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class ListLabels
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc danh sách nhãn và quyền sửa nhãn trong kho GitHub.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Đọc danh sách nhãn và quyền sửa nhãn trong kho GitHub.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        return ['labels' => array_map(LabelInput::normalize(...), $this->access->all($scope, 'labels')), 'canWrite' => $scope['canWrite']];
    }
}
