<?php

declare(strict_types=1);

namespace App\Git\History;

/*
 * MỘT DÒNG TRONG "NHẬT KÝ" LỊCH SỬ (`git log`) = một commit.
 *
 * Commit giống như một lần "lưu bản chụp" dự án, kèm lời ghi chú. Mỗi LogEntry gồm:
 *   hash / shortHash : mã định danh đầy đủ / rút gọn của commit.
 *   author / email   : ai tạo commit.
 *   date             : lúc nào (dạng chuẩn quốc tế, vd. 2026-12-06T10:30:00+07:00).
 *   subject          : dòng tiêu đề của lời ghi chú.
 *   body             : phần ghi chú chi tiết bên dưới tiêu đề (có thể rỗng).
 */
final class LogEntry
{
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

    // Đổi sang dạng danh sách "tên => giá trị" để gửi cho trang web.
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
