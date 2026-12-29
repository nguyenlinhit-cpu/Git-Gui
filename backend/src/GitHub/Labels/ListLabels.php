<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này lấy TOÀN BỘ danh sách các Nhãn (Labels) đang có của một kho GitHub
 *   kèm theo cờ `canWrite` cho biết người dùng hiện tại có được phép thêm, sửa,
 *   xóa nhãn hay chỉ được xem.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API danh sách nhãn khi mở màn hình quản
 *   lý Labels trên giao diện.
 * - Gọi tới:
 *   + `App\GitHub\Repository\RepositoryAccess` (`open()`, `all(..., 'labels')`)
 *     để tải toàn bộ các trang nhãn từ GitHub API.
 *   + `LabelInput::normalize()` để chuẩn hóa từng nhãn.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở `$scope` của kho GitHub để xác thực và lấy quyền `canWrite`.
 * 2. Tải hết mọi trang nhãn bằng `$this->access->all($scope, 'labels')`.
 * 3. Chuẩn hóa toàn bộ danh sách qua `LabelInput::normalize()` và trả kèm `canWrite`.
 * ============================================================================
 */
namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class ListLabels
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `ListLabels` với dịch vụ truy cập kho GitHub.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$access` (tùy chọn, mặc định tạo mới `RepositoryAccess`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Repository\RepositoryAccess` vào thuộc tính `$this->access`.
     *
     * Cách hoạt động:
     * - Bước 1: Gán `$access` vào thuộc tính chỉ đọc để hàm `run()` sử dụng.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Chức năng:
     * - Tải toàn bộ danh sách nhãn của kho `$owner/$repo` và cho biết người xem có
     *   quyền chỉnh sửa nhãn hay không.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     * - Đầu ra: Mảng gồm `labels` (danh sách nhãn đã chuẩn hóa) và `canWrite` (boolean).
     *
     * Gọi đến đâu:
     * - Gọi `$this->access->open($owner, $repo)` để lấy `$scope`.
     * - Gọi `$this->access->all($scope, 'labels')` để tự động tải đủ mọi trang nhãn từ GitHub.
     * - Gọi `LabelInput::normalize(...)` để chuẩn hóa từng nhãn.
     *
     * Cách hoạt động:
     * - Bước 1: Mở `$scope` của kho lưu trữ.
     * - Bước 2: Gọi `all($scope, 'labels')` lấy toàn bộ nhãn, biến đổi từng phần tử qua
     *   `LabelInput::normalize`, rồi đóng gói trả về cùng quyền `$scope['canWrite']`.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        return ['labels' => array_map(LabelInput::normalize(...), $this->access->all($scope, 'labels')), 'canWrite' => $scope['canWrite']];
    }
}
