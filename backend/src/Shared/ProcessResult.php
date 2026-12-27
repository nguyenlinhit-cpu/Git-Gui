<?php

declare(strict_types=1);

namespace App\Shared;

// Kết quả của một lần chạy chương trình ngoài (git, gh, ...).
final class ProcessResult
{
    public function __construct(
        public readonly string $stdout,
        public readonly string $stderr,
        public readonly int $exitCode,
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->exitCode === 0;
    }
}
