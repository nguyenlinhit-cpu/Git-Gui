<?php

declare(strict_types=1);

namespace App\Git;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa đối tượng "biên bản kết quả" (`GitResult`) sau mỗi lần chạy một
 *   lệnh Git. Giống như khi bạn gõ một lệnh trên màn hình đen terminal, chương
 *   trình sẽ trả về 3 thông tin: nội dung kết quả chính (`stdout`), thông báo lỗi
 *   hoặc cảnh báo (`stderr`), và mã trạng thái kết thúc (`exitCode`, với 0 nghĩa
 *   là thành công). Class này gom gọn 3 thông tin đó thành một gói bất biến (readonly).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được tạo và trả về bởi `GitRunner::run()`.
 *   - Được nhận và đọc dữ liệu bởi `GitRepository` và toàn bộ các class nghiệp vụ
 *     Git trong `backend/src/Git/*` (như đọc status, diff, log, blame, commit, push...).
 *   - Không phụ thuộc hay gọi sang bất kỳ class nào khác.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. `GitRunner` sau khi chạy xong lệnh Git sẽ đóng gói `$stdout`, `$stderr`, `$exitCode`
 *      vào `new GitResult(...)`.
 *   2. Các lớp khác đọc trực tiếp `$result->stdout`, `$result->stderr`, `$result->exitCode`
 *      hoặc gọi `$result->isSuccess()` để biết lệnh có thành công hay không.
 * =============================================================================
 */
final class GitResult
{
    /**
     * Chức năng:
     *   Khởi tạo "biên bản" lưu giữ toàn bộ đầu ra và mã kết thúc của một lần chạy lệnh Git.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $stdout   (string): Nội dung kết quả bình thường mà Git in ra.
     *       + $stderr   (string): Nội dung lỗi hoặc cảnh báo mà Git in ra.
     *       + $exitCode (int): Mã kết thúc tiến trình (0 = thành công, số khác = có lỗi).
     *   - Đầu ra: Đối tượng `GitResult` chỉ đọc (readonly), không ai sửa đổi được sau khi tạo.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ gán các thuộc tính readonly.
     *
     * Cách hoạt động:
     *   - Bước 1: Lưu trực tiếp 3 tham số `$stdout`, `$stderr`, `$exitCode` vào thuộc tính đối tượng.
     */
    public function __construct(
        public readonly string $stdout,
        public readonly string $stderr,
        public readonly int $exitCode,
    ) {
    }

    /**
     * Chức năng:
     *   Kiểm tra nhanh xem lệnh Git vừa chạy có thành công hay không.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (bool) `true` nếu lệnh thành công (`$exitCode === 0`), ngược lại `false`.
     *
     * Gọi đến đâu:
     *   - Chỉ so sánh thuộc tính `$this->exitCode` của chính đối tượng này.
     *
     * Cách hoạt động:
     *   - Bước 1: So sánh nghiêm ngặt `$this->exitCode === 0` và trả về kết quả đúng/sai.
     */
    public function isSuccess(): bool
    {
        return $this->exitCode === 0;
    }
}
