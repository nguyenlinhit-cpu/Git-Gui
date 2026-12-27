<?php

declare(strict_types=1);

namespace App\GitHub;

// Lỗi khi chạy hoặc tìm GitHub CLI (`gh`).
class GhException extends \RuntimeException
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
