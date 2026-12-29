<?php

declare(strict_types=1);

namespace App\Git\Blame;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa đối tượng dữ liệu (DTO) `BlameLine`, đại diện cho thông tin nguồn gốc
 *   của ĐÚNG MỘT DÒNG văn bản trong file khi chạy tính năng "Blame" (`git blame`).
 *   Hãy tưởng tượng bạn mở một cuốn sổ chung và muốn biết mỗi câu văn trong trang
 *   do ai viết lần cuối, vào ngày giờ nào, và thuộc lần sửa (commit) nào — mỗi
 *   `BlameLine` chính là hồ sơ chi tiết của một dòng như vậy.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được khởi tạo bên trong `ReadLineAuthors::flush()` khi phân tích đầu ra của `git blame`.
 *   - Được chuyển thành mảng qua `toArray()` tại Router/API (endpoint `/api/blame`)
 *     để trả JSON cho giao diện web hiển thị bảng blame từng dòng.
 *   - Chỉ gọi hàm chuẩn `substr()` và `gmdate()` của PHP.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Nhận toàn bộ thông tin tác giả, mã commit, số thứ tự dòng và nội dung dòng khi khởi tạo.
 *   2. Lưu trữ ở dạng chỉ đọc (`readonly`) để dữ liệu không bị thay đổi ngoài ý muốn.
 *   3. Khi cần gửi ra giao diện, hàm `toArray()` tự động bổ sung mã rút gọn 7 ký tự (`shortHash`)
 *      và chuỗi ngày giờ chuẩn ISO-8601 (`authorDate`).
 * =============================================================================
 */
final class BlameLine
{
    /**
     * Chức năng:
     *   Khởi tạo một bản ghi `BlameLine` chứa đầy đủ thông tin truy nguồn cho một dòng trong file.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $hash         (string): Mã định danh đầy đủ của commit đã sửa dòng này (40 hoặc 64 ký tự hex).
     *       + $originalLine (int): Số thứ tự của dòng tại thời điểm commit gốc đó.
     *       + $finalLine    (int): Số thứ tự của dòng trong file ở phiên bản đang xem.
     *       + $author       (string): Tên tác giả đã viết dòng.
     *       + $email        (string): Địa chỉ email tác giả (đã bỏ cặp dấu `< >`).
     *       + $authorTime   (int): Dấu thời gian Unix (số giây kể từ 01/01/1970 UTC).
     *       + $summary      (string): Dòng tiêu đề tóm tắt của commit.
     *       + $content      (string): Nội dung văn bản thực tế của chính dòng code đó.
     *       + $boundary     (bool): `true` nếu commit này là commit ranh giới/khởi thủy (không truy sâu hơn được).
     *   - Đầu ra: Đối tượng `BlameLine` bất biến (readonly).
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ gán các tham số vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Lưu trực tiếp toàn bộ 9 thông tin vào thuộc tính công khai chỉ đọc của đối tượng.
     */
    public function __construct(
        public readonly string $hash,
        public readonly int $originalLine,
        public readonly int $finalLine,
        public readonly string $author,
        public readonly string $email,
        public readonly int $authorTime,
        public readonly string $summary,
        public readonly string $content,
        public readonly bool $boundary,
    ) {
    }

    /**
     * Chức năng:
     *   Chuyển đổi đối tượng `BlameLine` sang mảng khóa-giá trị (associative array)
     *   để dễ dàng mã hóa JSON gửi về cho giao diện web.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (array) Mảng chứa toàn bộ thuộc tính của dòng kèm `shortHash` (7 ký tự đầu)
     *     và `authorDate` (ngày giờ chuẩn ISO 8601 dạng UTC).
     *
     * Gọi đến đâu:
     *   - Gọi `substr()` của PHP để cắt 7 ký tự đầu của `$this->hash`.
     *   - Gọi `gmdate('c', $this->authorTime)` để định dạng dấu thời gian thành chuỗi ngày giờ dễ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Tạo và trả về mảng gồm 11 trường thông tin phục vụ trực tiếp cho bảng Blame ở frontend.
     */
    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'shortHash' => substr($this->hash, 0, 7),
            'originalLine' => $this->originalLine,
            'finalLine' => $this->finalLine,
            'author' => $this->author,
            'email' => $this->email,
            'authorTime' => $this->authorTime,
            'authorDate' => gmdate('c', $this->authorTime),
            'summary' => $this->summary,
            'content' => $this->content,
            'boundary' => $this->boundary,
        ];
    }
}
