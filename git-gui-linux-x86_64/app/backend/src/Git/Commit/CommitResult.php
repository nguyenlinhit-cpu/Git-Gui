<?php
/**
 * Làm gì: Giữ mã nhận diện và kết quả của bản lưu vừa tạo.
 */


declare(strict_types=1);

namespace App\Git\Commit;


final class CommitResult
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ mã nhận diện và kết quả của bản lưu vừa tạo.
     */
    public function __construct(
        public readonly string $hash,
        public readonly string $shortHash,
        public readonly string $output,
    ) {
    }

    /**
     * Làm gì: Chuyển đổi đối tượng phần hỗ trợ tương ứng thành mảng kết hợp (key => value) để dễ dàng chuyển sang định dạng JSON (văn bản dữ liệu theo tên và giá trị) gửi về trang web.
     * Cách làm:
     * 1. Đóng gói và đưa ra kết quả mảng gồm đúng 3 cặp khóa-giá trị.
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
