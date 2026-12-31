<?php

declare(strict_types=1);

namespace App\Git\History;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa đối tượng dữ liệu (DTO) `LogEntry` — đại diện cho MỘT MỤC (một commit)
 *   trong trang nhật ký lịch sử (`git log`).
 *   Mỗi lần lập trình viên nhấn Commit sẽ sinh ra một dòng nhật ký ghi rõ: mã commit
 *   đầy đủ, mã rút gọn, tên và email tác giả, ngày giờ tạo, tiêu đề ngắn và nội dung
 *   mô tả chi tiết bên dưới.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được khởi tạo bên trong `ReadCommitHistory::run()` sau khi tách chuỗi đầu ra `git log`.
 *   - Được gọi `toArray()` tại Router/API (endpoint `/api/log`) để trả mảng JSON cho
 *     giao diện hiển thị danh sách lịch sử commit.
 *   - Không phụ thuộc hay gọi sang class ngoài nào.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Nhận 7 trường thông tin của một commit và giữ bất biến (`readonly`).
 *   2. Cung cấp hàm `toArray()` để chuyển nhanh sang mảng khóa-giá trị cho JSON.
 * =============================================================================
 */
final class LogEntry
{
    /**
     * Chức năng:
     *   Khởi tạo đối tượng mô tả thông tin của một commit trong lịch sử Git.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $hash      (string): Mã hash đầy đủ của commit (40 hoặc 64 ký tự hex).
     *       + $shortHash (string): Mã hash rút gọn (thường 7 ký tự) để dễ đọc.
     *       + $author    (string): Tên tác giả tạo commit.
     *       + $email     (string): Email tác giả tạo commit.
     *       + $date      (string): Ngày giờ commit theo chuẩn ISO-8601 (vd. `2026-12-06T10:30:00+07:00`).
     *       + $subject   (string): Dòng tiêu đề chính của lời ghi chú commit.
     *       + $body      (string): Phần mô tả chi tiết phía dưới tiêu đề (có thể là chuỗi rỗng).
     *   - Đầu ra: Đối tượng `LogEntry` chỉ đọc (readonly).
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu trực tiếp 7 thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Gán 7 giá trị đầu vào vào các thuộc tính công khai chỉ đọc của đối tượng.
     */
    public function __construct(
        public readonly string $hash,
        public readonly string $shortHash,
        public readonly string $author,
        public readonly string $email,
        public readonly string $date,
        public readonly string $subject,
        public readonly string $body,
    ) {
    }

    /**
     * Chức năng:
     *   Chuyển đổi đối tượng `LogEntry` thành mảng kết hợp (`key => value`)
     *   để dễ dàng chuyển sang JSON trả về giao diện web.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (array) Mảng chứa 7 khóa: `'hash'`, `'shortHash'`, `'author'`,
     *     `'email'`, `'date'`, `'subject'`, `'body'`.
     *
     * Gọi đến đâu:
     *   - Chỉ đọc các thuộc tính của chính đối tượng hiện tại.
     *
     * Cách hoạt động:
     *   - Bước 1: Đóng gói và trả về mảng gồm đầy đủ 7 thông tin của commit.
     */
    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'shortHash' => $this->shortHash,
            'author' => $this->author,
            'email' => $this->email,
            'date' => $this->date,
            'subject' => $this->subject,
            'body' => $this->body,
        ];
    }
}
