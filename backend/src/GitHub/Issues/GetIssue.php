<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này dùng để lấy thông tin chi tiết của MỘT Issue cụ thể trên GitHub
 *   theo số thứ tự (ví dụ: Issue #15).
 * - Hiểu đơn giản: đây là cổng đọc ngắn gọn nhất cho hành động "nhấn vào một
 *   issue trong danh sách để mở trang chi tiết của nó".
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API xem chi tiết issue trên backend.
 * - Gọi tới: `App\GitHub\Issues\IssueRepository` (`open()`, `read()`, `normalize()`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở `$scope` của kho GitHub và xác nhận kho đang bật tính năng Issues.
 * 2. Gọi `read()` để tải dữ liệu thô của issue số `$number` (và chặn trường hợp
 *    số đó thực ra là Pull Request).
 * 3. Chuẩn hóa dữ liệu issue kèm các cờ quyền sửa/bình luận rồi trả về.
 * ============================================================================
 */
namespace App\GitHub\Issues;
final class GetIssue
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `GetIssue` với lớp tiện ích `IssueRepository`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` (tùy chọn, mặc định tạo mới `IssueRepository`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Issues\IssueRepository` vào thuộc tính `$this->repository`.
     *
     * Cách hoạt động:
     * - Bước 1: Gán `$repository` vào thuộc tính chỉ đọc để hàm `run()` sử dụng.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Chức năng:
     * - Đọc và chuẩn hóa thông tin chi tiết của issue số `$number` thuộc kho `$owner/$repo`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     *   + `$number`: số thứ tự nguyên dương của issue cần xem.
     * - Đầu ra: Mảng thông tin chi tiết issue đã chuẩn hóa (tiêu đề, nội dung, nhãn,
     *   người gán, trạng thái, các cờ quyền sửa/bình luận...).
     *
     * Gọi đến đâu:
     * - Gọi `$this->repository->open($owner, $repo)` để xác thực kho.
     * - Gọi `$this->repository->read($scope, $number)` để tải dữ liệu thô của issue từ GitHub.
     * - Gọi `$this->repository->normalize(..., $scope)` để chuẩn hóa trước khi trả về.
     *
     * Cách hoạt động:
     * - Bước 1: Mở `$scope` của kho GitHub.
     * - Bước 2: Đọc dữ liệu issue số `$number` và chuẩn hóa ngay thành cấu trúc đồng nhất cho giao diện.
     */
    public function run(string $owner, string $repo, int $number): array
    {
        $scope = $this->repository->open($owner, $repo);
        return $this->repository->normalize($this->repository->read($scope, $number), $scope);
    }
}
