<?php

declare(strict_types=1);

namespace App\Git\Commit;

/*
 * KẾT QUẢ SAU KHI COMMIT (lưu một "bản chụp" các thay đổi vào lịch sử).
 *
 *   hash      : mã định danh đầy đủ của commit vừa tạo (40 ký tự, như số CMND của commit).
 *   shortHash : mã rút gọn (khoảng 7 ký tự) cho dễ nhìn.
 *   output    : thông báo git in ra sau khi commit.
 */
final class CommitResult
{
    public function __construct(
        public readonly string $hash,
        public readonly string $shortHash,
        public readonly string $output,
    ) {
    }

    // Đổi sang dạng danh sách "tên => giá trị" để gửi cho trang web.
    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'shortHash' => $this->shortHash,
            'output' => $this->output,
        ];
    }
}
