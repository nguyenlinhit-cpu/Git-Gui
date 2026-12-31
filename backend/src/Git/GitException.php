<?php

declare(strict_types=1);

namespace App\Git;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa "phiếu báo lỗi" (Exception) chuyên biệt cho mọi thao tác với Git
 *   trong ứng dụng Git GUI. Bất cứ khi nào có sự cố xảy ra (không tìm thấy Git
 *   trên máy, lệnh Git thất bại, chạy quá thời gian chờ, thư mục không phải repo,
 *   hoặc người dùng nhập dữ liệu không hợp lệ), hệ thống sẽ "ném" (throw) đối
 *   tượng GitException này ra.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được khởi tạo và ném ra (throw) từ hầu hết các class trong namespace App\Git
 *     (GitLocator, GitRunner, GitRepository và các chức năng con như Commit, Push, Diff...).
 *   - Được bắt lại (catch) tại tầng định tuyến API (backend/src/Router.php hoặc
 *     public/router.php) để chuyển thành phản hồi lỗi JSON dễ hiểu gửi về giao diện web.
 *   - Kế thừa từ class chuẩn \RuntimeException của PHP.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Khi có lỗi, code gọi `new GitException(...)` truyền vào câu báo lỗi tiếng Việt
 *      kèm thông tin kỹ thuật từ Git (mã thoát exitCode và nội dung lỗi stderr).
 *   2. Hàm khởi tạo lưu các thông tin đó ở dạng chỉ đọc (readonly) và gọi hàm khởi tạo
 *      của \RuntimeException để giữ nguyên cơ chế báo lỗi chuẩn của PHP.
 *   3. Khi bay ngược lên router, tầng trên đọc message, exitCode và stderr để trả cho người dùng.
 * =============================================================================
 */
class GitException extends \RuntimeException
{
    /**
     * Chức năng:
     *   Tạo một đối tượng phiếu báo lỗi GitException chứa đầy đủ thông báo dễ hiểu
     *   cho người dùng lẫn thông tin chi tiết kỹ thuật từ tiến trình Git.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $message  (string): Câu báo lỗi dễ hiểu bằng tiếng Việt hiển thị lên giao diện.
     *       + $exitCode (int|null): Mã kết thúc của lệnh Git (0 = thành công, khác 0 = lỗi; null nếu lỗi xảy ra trước khi chạy Git).
     *       + $stderr   (string): Chuỗi báo lỗi gốc mà Git in ra (thường bằng tiếng Anh) để tiện tra cứu nguyên nhân.
     *       + $previous (\Throwable|null): Lỗi gốc trước đó gây ra lỗi này (nếu có) để giữ vết (stack trace).
     *   - Đầu ra: Khởi tạo xong đối tượng GitException với 2 thuộc tính chỉ đọc công khai $exitCode và $stderr.
     *
     * Gọi đến đâu:
     *   - Gọi `parent::__construct($message, 0, $previous)` của class \RuntimeException trong PHP.
     *
     * Cách hoạt động:
     *   - Bước 1: Tự động gán $exitCode và $stderr vào thuộc tính readonly của đối tượng (nhờ cú pháp constructor property promotion của PHP 8).
     *   - Bước 2: Truyền $message, mã lỗi mặc định 0 và lỗi gốc $previous lên lớp cha \RuntimeException.
     */
    public function __construct(
        string $message,
        public readonly ?int $exitCode = null,
        public readonly string $stderr = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
