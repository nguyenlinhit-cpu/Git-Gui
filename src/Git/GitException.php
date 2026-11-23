<?php

declare(strict_types=1);

namespace App\Git;

// Lỗi khi không chạy được git (không tìm thấy, hết thời gian chờ, ...).
class GitException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $exitCode = null,
        public readonly string $stderr = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
