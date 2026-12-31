<?php

declare(strict_types=1);

namespace App\Git\Diff;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa đối tượng dữ liệu (DTO) `DiffResult` — gói chứa toàn bộ kết quả
 *   của một lần so sánh thay đổi (`git diff` hoặc `git show`).
 *   Kết quả gồm 2 phần song song:
 *     1. `$raw`: toàn bộ văn bản diff nguyên gốc để giao diện tô màu xanh/đỏ từng dòng.
 *     2. `$files`: danh sách các `DiffFile` tóm tắt số dòng thêm/xóa của từng file
 *        để hiển thị thanh thống kê và điều hướng nhanh theo file.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được tạo và trả về bởi `CompareChanges::parse()`.
 *   - Được gọi `toArray()` tại Router/API (endpoint `/api/diff`) để chuyển sang JSON.
 *   - Gọi tới `DiffFile::toArray()` cho từng file nằm bên trong `$this->files`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Nhận chuỗi diff gốc `$raw` và danh sách `DiffFile` lưu ở dạng chỉ đọc (`readonly`).
 *   2. Khi gửi ra API, hàm `toArray()` biến đổi cả `$raw` và từng phần tử `DiffFile`
 *      thành cấu trúc mảng thuần PHP sẵn sàng cho `json_encode()`.
 * =============================================================================
 */
final class DiffResult
{
    /**
     * Chức năng:
     *   Khởi tạo đối tượng gói toàn bộ kết quả của một lần so sánh diff.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $raw   (string): Nguyên văn chuỗi diff mà Git in ra.
     *       + $files (list<DiffFile>): Danh sách tóm tắt từng file có thay đổi.
     *   - Đầu ra: Đối tượng `DiffResult` chỉ đọc (readonly).
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu 2 thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Gán trực tiếp `$raw` và `$files` vào thuộc tính đối tượng.
     *
     * @param string         $raw   Nguyên văn kết quả git diff.
     * @param list<DiffFile> $files Tóm tắt từng file thay đổi.
     */
    public function __construct(
        public readonly string $raw,
        public readonly array $files,
    ) {
    }

    /**
     * Chức năng:
     *   Chuyển đổi toàn bộ kết quả diff (cả văn bản gốc lẫn danh sách `DiffFile` bên trong)
     *   sang mảng PHP để mã hóa JSON trả về cho giao diện web.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (array) Mảng gồm 2 khóa: `'raw'` (string) và `'files'` (list<array>).
     *
     * Gọi đến đâu:
     *   - Gọi `array_map()` của PHP và gọi `DiffFile::toArray()` trên từng phần tử trong `$this->files`.
     *
     * Cách hoạt động:
     *   - Bước 1: Giữ nguyên chuỗi `$this->raw` dưới khóa `'raw'`.
     *   - Bước 2: Dùng `array_map()` chuyển từng `DiffFile` sang mảng rồi gắn vào khóa `'files'`.
     */
    public function toArray(): array
    {
        return [
            'raw' => $this->raw,
            'files' => array_map(
                static fn (DiffFile $file): array => $file->toArray(),
                $this->files,
            ),
        ];
    }
}
