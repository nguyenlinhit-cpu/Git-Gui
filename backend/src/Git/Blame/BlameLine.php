<?php
/**
 * Làm gì: Giữ thông tin người sửa và bản lưu tương ứng với một dòng trong tệp.
 */


declare(strict_types=1);

namespace App\Git\Blame;


final class BlameLine
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ thông tin người sửa và bản lưu tương ứng với một dòng trong tệp.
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
     * Làm gì: Chuyển đổi đối tượng phần hỗ trợ tương ứng sang mảng khóa-giá trị (associative array) để dễ dàng mã hóa JSON (văn bản dữ liệu theo tên và giá trị) gửi về cho giao diện web.
     * Cách làm:
     * 1. Tạo và đưa ra kết quả mảng gồm 11 trường thông tin phục vụ trực tiếp cho bảng Blame ở giao diện.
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
