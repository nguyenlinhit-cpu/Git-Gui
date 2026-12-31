<?php
/**
 * Làm gì: Giữ thông tin của một bản lưu trong lịch sử Git.
 */


declare(strict_types=1);

namespace App\Git\History;


final class LogEntry
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ thông tin của một bản lưu trong lịch sử Git.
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
     * Làm gì: Chuyển đổi đối tượng phần hỗ trợ tương ứng thành mảng kết hợp (key => value) để dễ dàng chuyển sang JSON (văn bản dữ liệu theo tên và giá trị) đưa ra kết quả giao diện web.
     * Cách làm:
     * 1. Đóng gói và đưa ra kết quả mảng gồm đầy đủ 7 thông tin của bản lưu.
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
