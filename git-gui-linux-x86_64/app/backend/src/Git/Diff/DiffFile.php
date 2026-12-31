<?php

declare(strict_types=1);

namespace App\Git\Diff;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa đối tượng dữ liệu (DTO) `DiffFile`, lưu giữ bản tóm tắt thay đổi
 *   của ĐÚNG MỘT FILE trong kết quả so sánh (`git diff` / `git show`).
 *   Mỗi `DiffFile` cho biết tên file trước/sau khi đổi, tổng số dòng được thêm,
 *   tổng số dòng bị xóa, và danh sách vị trí các cụm dòng sửa đổi (hunk).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được tạo bởi `CompareChanges::flush()` trong quá trình đọc văn bản diff.
 *   - Được chứa bên trong `DiffResult::$files` và chuyển sang mảng qua `toArray()`
 *     khi `DiffResult::toArray()` chuẩn bị dữ liệu JSON cho endpoint `/api/diff`.
 *   - Không phụ thuộc hay gọi sang class ngoài nào.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Nhận thông tin thống kê của một file đã được phân tích và lưu ở dạng chỉ đọc (`readonly`).
 *   2. Cung cấp hàm `toArray()` để chuyển toàn bộ dữ liệu file thành mảng JSON gửi về giao diện.
 * =============================================================================
 */
final class DiffFile
{
    /**
     * Chức năng:
     *   Khởi tạo bản tóm tắt thay đổi của một file trong kết quả diff.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $path      (string): Tên đường dẫn chính để hiển thị trên giao diện.
     *       + $oldPath   (string|null): Đường dẫn trước khi đổi (`null` nếu là file mới tạo).
     *       + $newPath   (string|null): Đường dẫn sau khi đổi (`null` nếu là file bị xóa).
     *       + $additions (int): Tổng số dòng thêm mới (`+`).
     *       + $deletions (int): Tổng số dòng bị xóa (`-`).
     *       + $hunks     (list<array>): Danh sách các đoạn thay đổi (hunk), mỗi đoạn chứa
     *         `header`, `oldStart`, `oldLines`, `newStart`, `newLines`.
     *   - Đầu ra: Đối tượng `DiffFile` chỉ đọc (readonly).
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu trực tiếp 6 thuộc tính readonly.
     *
     * Cách hoạt động:
     *   - Bước 1: Gán nguyên vẹn 6 giá trị đầu vào vào các thuộc tính công khai chỉ đọc của đối tượng.
     */
    public function __construct(
        public readonly string $path,
        public readonly ?string $oldPath,
        public readonly ?string $newPath,
        public readonly int $additions,
        public readonly int $deletions,
        public readonly array $hunks,
    ) {
    }

    /**
     * Chức năng:
     *   Chuyển đổi đối tượng `DiffFile` sang mảng khóa-giá trị để nhúng vào JSON trả về frontend.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (array) Mảng gồm 6 khóa: `'path'`, `'oldPath'`, `'newPath'`, `'additions'`, `'deletions'`, `'hunks'`.
     *
     * Gọi đến đâu:
     *   - Chỉ đọc các thuộc tính của chính đối tượng hiện tại (thường được gọi từ `DiffResult::toArray()`).
     *
     * Cách hoạt động:
     *   - Bước 1: Trả về mảng kết hợp chứa toàn bộ 6 trường thống kê của file.
     */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'oldPath' => $this->oldPath,
            'newPath' => $this->newPath,
            'additions' => $this->additions,
            'deletions' => $this->deletions,
            'hunks' => $this->hunks,
        ];
    }
}
