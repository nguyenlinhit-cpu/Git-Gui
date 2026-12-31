<?php
/**
 * Làm gì: Giữ nội dung và trạng thái thành công hoặc thất bại của một lần chạy Git.
 */


declare(strict_types=1);

namespace App\Git;


final class GitResult
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ nội dung và trạng thái thành công hoặc thất bại của một lần chạy Git.
     */
    public function __construct(
        public readonly string $stdout,
        public readonly string $stderr,
        public readonly int $exitCode,
    ) {
    }

    /**
     * Làm gì: Kiểm tra nhanh xem lệnh Git vừa chạy có thành công hay không.
     */
    public function isSuccess(): bool
    {
        return $this->exitCode === 0;
    }
}
