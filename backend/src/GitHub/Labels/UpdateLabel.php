<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý việc CHỈNH SỬA một Nhãn (Label) đã có trên kho GitHub:
 *   đổi tên nhãn (từ tên cũ `$original` sang tên mới `$name`), đổi màu sắc,
 *   đổi mô tả hoặc thay đổi trạng thái lưu trữ (`archived`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API cập nhật nhãn khi người dùng sửa
 *   nhãn trong màn hình quản lý Labels.
 * - Gọi tới:
 *   + `LabelInput::name()`, `LabelInput::payload()`, `LabelInput::normalize()`.
 *   + `App\GitHub\Repository\RepositoryAccess` (`open(..., true)`, `write(..., 'PATCH', ...)`)
 *     để xác nhận quyền ghi và gửi yêu cầu `PATCH /labels/{original}` lên GitHub API.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tên nhãn gốc (`$original`) và kiểm tra bộ dữ liệu mới (`$name`, `$color`,
 *    `$description`) qua `LabelInput`.
 * 2. Đổi khóa `name` thành `new_name` (đúng định dạng mà GitHub API `PATCH /labels/{name}`
 *    yêu cầu) và bổ sung cờ `archived`.
 * 3. Mở `$scope` ở chế độ yêu cầu quyền ghi (`true`), mã hóa URL tên cũ, gửi `PATCH`
 *    và chuẩn hóa dữ liệu nhãn sau cập nhật trước khi trả về.
 * ============================================================================
 */
namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class UpdateLabel
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `UpdateLabel` với công cụ truy cập kho GitHub.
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
     * - Cập nhật tên, màu sắc, mô tả và trạng thái lưu trữ của một nhãn hiện có trên kho `$owner/$repo`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`, `$repo`: tên chủ kho và tên kho lưu trữ.
     *   + `$original`: tên hiện tại (tên cũ) của nhãn dùng để định vị trên GitHub.
     *   + `$name`: tên mới của nhãn (có thể giữ nguyên như tên cũ).
     *   + `$color`: mã màu hex 6 ký tự (có hoặc không có dấu `#`).
     *   + `$description`: mô tả mới của nhãn (tối đa 100 ký tự).
     *   + `$archived`: `true` nếu muốn đưa nhãn vào trạng thái lưu trữ, `false` nếu kích hoạt lại.
     * - Đầu ra: Mảng thông tin nhãn sau khi cập nhật đã chuẩn hóa (`name`, `color`, `description`, `archived`).
     *
     * Gọi đến đâu:
     * - Gọi `LabelInput::name($original)` và `LabelInput::payload($name, $color, $description)`.
     * - Gọi `$this->access->open($owner, $repo, true)` để mở kho ở chế độ cần quyền ghi.
     * - Gọi `$this->access->write($scope, 'labels/' . rawurlencode($original), 'PATCH', $payload)`.
     * - Gọi `LabelInput::normalize(...)` để chuẩn hóa kết quả trả về.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên nhãn gốc `$original` và đóng gói dữ liệu mới qua `LabelInput::payload()`.
     * - Bước 2: Chuyển khóa `name` sang `new_name` (theo chuẩn API cập nhật nhãn của GitHub)
     *   và gán thêm trường `archived`.
     * - Bước 3: Mở `$scope` với yêu cầu quyền ghi (`true`), mã hóa URL tên gốc `$original`,
     *   gửi yêu cầu `PATCH` rồi chuẩn hóa nhãn kết quả trả về.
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
