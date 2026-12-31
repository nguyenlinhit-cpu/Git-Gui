<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý việc TẠO MỚI một Nhãn (Label) trên kho GitHub (ví dụ: nhãn
 *   `bug` màu đỏ, `enhancement` màu xanh...) để phân loại các Issue và Pull Request.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API tạo nhãn mới khi người dùng bấm lưu
 *   nhãn trong phần quản lý Labels trên giao diện.
 * - Gọi tới:
 *   + `LabelInput::payload()` để kiểm tra tên, mã màu hex và mô tả của nhãn.
 *   + `App\GitHub\Repository\RepositoryAccess` (`open(..., true)`, `write(..., 'labels', 'POST', ...)`)
 *     để xác nhận quyền ghi vào kho và gửi yêu cầu tạo nhãn lên GitHub API.
 *   + `LabelInput::normalize()` để chuẩn hóa nhãn trả về từ GitHub.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra và đóng gói tên, màu, mô tả nhãn qua `LabelInput::payload()`.
 * 2. Mở `$scope` của kho ở chế độ yêu cầu quyền ghi (`requireWrite = true`).
 * 3. Gửi `POST /labels` lên GitHub và chuẩn hóa dữ liệu nhãn vừa tạo trước khi trả về.
 * ============================================================================
 */
namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class CreateLabel
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `CreateLabel` với công cụ truy cập API kho GitHub.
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
     * - Kiểm tra dữ liệu đầu vào, xác nhận quyền ghi và tạo một nhãn mới trên kho `$owner/$repo`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`, `$repo`: tên chủ kho và tên kho lưu trữ.
     *   + `$name`: tên nhãn (tối đa 50 ký tự, không rỗng).
     *   + `$color`: mã màu thập lục phân 6 ký tự (có hoặc không có dấu `#`).
     *   + `$description`: mô tả ngắn cho nhãn (tối đa 100 ký tự, có thể rỗng).
     * - Đầu ra: Mảng thông tin nhãn vừa tạo đã chuẩn hóa (`name`, `color`, `description`, `archived`).
     *
     * Gọi đến đâu:
     * - Gọi `LabelInput::payload($name, $color, $description)` để xác thực và đóng gói dữ liệu.
     * - Gọi `$this->access->open($owner, $repo, true)` để mở kho ở chế độ cần quyền ghi.
     * - Gọi `$this->access->write($scope, 'labels', 'POST', $payload)` để tạo nhãn trên GitHub.
     * - Gọi `LabelInput::normalize(...)` để chuẩn hóa kết quả trả về.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên, màu, mô tả bằng `LabelInput::payload()`.
     * - Bước 2: Mở `$scope` với cờ bắt buộc có quyền ghi (`true`).
     * - Bước 3: Gửi `POST` tạo nhãn lên GitHub và chuẩn hóa dữ liệu nhãn trả về.
     */
    public function run(string $owner, string $repo, string $name, string $color, string $description): array
    {
        $payload = LabelInput::payload($name, $color, $description);
        // Tham số thứ 3 = true yêu cầu người dùng phải có quyền ghi (push/write) và kho chưa bị archived
        $scope = $this->access->open($owner, $repo, true);
        return LabelInput::normalize($this->access->write($scope, 'labels', 'POST', $payload)['data']);
    }
}
