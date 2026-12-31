<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý việc XÓA một Nhãn (Label) khỏi kho GitHub theo tên nhãn.
 * - Khi xóa nhãn, nhãn sẽ bị gỡ khỏi danh sách nhãn của kho lưu trữ trên GitHub.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API xóa nhãn khi người dùng xác nhận xóa
 *   một nhãn trong màn hình quản lý Labels.
 * - Gọi tới:
 *   + `LabelInput::name()` để kiểm tra tên nhãn đầu vào hợp lệ.
 *   + `App\GitHub\Repository\RepositoryAccess` (`open(..., true)`, `write(..., 'DELETE')`)
 *     để kiểm tra quyền ghi và gọi `DELETE /labels/{name}` trên GitHub API.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tên nhãn hợp lệ (không rỗng, tối đa 50 ký tự, không có ký tự điều khiển).
 * 2. Mở `$scope` ở chế độ yêu cầu quyền ghi (`true`).
 * 3. Mã hóa URL tên nhãn (`rawurlencode`) để xử lý an toàn khoảng trắng/ký tự đặc biệt,
 *    gửi lệnh `DELETE` lên GitHub và trả lại tên nhãn vừa xóa.
 * ============================================================================
 */
namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class DeleteLabel
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `DeleteLabel` với dịch vụ truy cập kho GitHub.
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
     * - Xóa vĩnh viễn một nhãn có tên `$name` khỏi kho GitHub `$owner/$repo`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`, `$repo`: tên chủ kho và tên kho lưu trữ.
     *   + `$name`: tên nhãn cần xóa.
     * - Đầu ra: Mảng `['name' => $name]` xác nhận tên nhãn đã được xóa thành công.
     *
     * Gọi đến đâu:
     * - Gọi `LabelInput::name($name)` để kiểm tra tên nhãn hợp lệ.
     * - Gọi `$this->access->open($owner, $repo, true)` để xác thực quyền ghi vào kho.
     * - Gọi `$this->access->write($scope, 'labels/' . rawurlencode($name), 'DELETE')`.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên nhãn `$name` hợp lệ.
     * - Bước 2: Mở `$scope` ở chế độ yêu cầu quyền ghi (`true`).
     * - Bước 3: Mã hóa URL tên nhãn (vì tên nhãn có thể chứa khoảng trắng, dấu `:`, `/`, tiếng Việt...)
     *   và gửi `DELETE` lên GitHub; xong thì trả về `['name' => $name]`.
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
