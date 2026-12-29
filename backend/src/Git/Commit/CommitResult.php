<?php

declare(strict_types=1);

namespace App\Git\Commit;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa đối tượng dữ liệu (DTO) `CommitResult` — "giấy biên nhận" trả về
 *   ngay sau khi tạo thành công một commit mới (một bản chụp mốc lịch sử dự án).
 *   Biên nhận này chứa mã định danh đầy đủ của commit, mã rút gọn dễ đọc và đoạn
 *   thông báo tóm tắt mà Git in ra.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được tạo và trả về bởi `CreateCommit::run()`.
 *   - Được chuyển thành mảng qua `toArray()` tại Router/API (endpoint `/api/commit`)
 *     để gửi phản hồi JSON về giao diện web.
 *   - Không phụ thuộc hay gọi sang bất kỳ class nào khác.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. `CreateCommit` sau khi chạy `git commit` thành công sẽ lấy mã hash mới nhất
 *      và đóng gói vào `new CommitResult($hash, $shortHash, $output)`.
 *   2. Tầng API gọi `$result->toArray()` để trả kết quả JSON gọn gàng cho frontend.
 * =============================================================================
 */
final class CommitResult
{
    /**
     * Chức năng:
     *   Khởi tạo đối tượng kết quả sau khi tạo commit thành công.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $hash      (string): Mã định danh đầy đủ của commit vừa tạo (40 hoặc 64 ký tự hex).
     *       + $shortHash (string): Mã rút gọn của commit (thường khoảng 7 ký tự) để hiển thị thân thiện.
     *       + $output    (string): Nội dung thông báo Git in ra (số file đổi, số dòng thêm/xóa...).
     *   - Đầu ra: Đối tượng `CommitResult` chỉ đọc (readonly).
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu trực tiếp 3 thuộc tính readonly.
     *
     * Cách hoạt động:
     *   - Bước 1: Gán `$hash`, `$shortHash`, `$output` vào thuộc tính công khai chỉ đọc của đối tượng.
     */
    public function __construct(
        public readonly string $hash,
        public readonly string $shortHash,
        public readonly string $output,
    ) {
    }

    /**
     * Chức năng:
     *   Chuyển đổi đối tượng `CommitResult` thành mảng kết hợp (`key => value`)
     *   để dễ dàng chuyển sang định dạng JSON gửi về trang web.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (array) Mảng gồm 3 khóa `'hash'`, `'shortHash'` và `'output'`.
     *
     * Gọi đến đâu:
     *   - Chỉ đọc 3 thuộc tính của chính đối tượng hiện tại.
     *
     * Cách hoạt động:
     *   - Bước 1: Đóng gói và trả về mảng gồm đúng 3 cặp khóa-giá trị.
     */
    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'shortHash' => $this->shortHash,
            'output' => $this->output,
        ];
    }
}
