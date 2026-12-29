<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: GitHubException.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Định nghĩa kiểu "phiếu báo lỗi chuyên dụng" cho mọi sự cố liên quan tới GitHub
 *      (ví dụ: chưa đăng nhập 401, không đủ quyền 403, không tìm thấy repo 404,
 *      mã xác nhận hết hạn 410, lỗi mạng/API GitHub 502...).
 *    - Giúp tầng xử lý HTTP bên ngoài biết chính xác cần trả về mã trạng thái HTTP nào
 *      và thông báo tiếng Việt thân thiện gì cho người dùng.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được ném (`throw`) bởi hầu hết các class trong `App\GitHub\*`.
 *    - Được bắt (`catch`) tại bộ định tuyến HTTP của backend để chuyển thành phản hồi JSON lỗi.
 *    - Kế thừa từ lớp chuẩn `\RuntimeException` của PHP.
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Khi có lỗi xảy ra, code chỉ cần `throw new GitHubException('Thông báo...', 401);`.
 *    - Đối tượng lỗi giữ lại cả thông điệp lỗi lẫn mã HTTP ở thuộc tính công khai `$status`.
 * ============================================================================
 */

namespace App\GitHub;

final class GitHubException extends \RuntimeException
{
    /**
     * Chức năng: Tạo một ngoại lệ GitHub mới kèm thông báo dễ hiểu và mã trạng thái HTTP tương ứng.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$message` (thông báo lỗi hiển thị cho người dùng), `$status` (mã HTTP, mặc định 400).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng ngoại lệ `GitHubException`).
     * Gọi đến đâu: `parent::__construct()` của `\RuntimeException`.
     * Cách hoạt động:
     *   - Bước 1: Lưu mã HTTP vào thuộc tính công khai `readonly int $status`.
     *   - Bước 2: Chuyển `$message` và `$status` lên constructor cha `\RuntimeException` để giữ chuẩn ngoại lệ PHP.
     */
    public function __construct(
        string $message,
        public readonly int $status = 400,
    ) {
        parent::__construct($message, $status);
    }
}
