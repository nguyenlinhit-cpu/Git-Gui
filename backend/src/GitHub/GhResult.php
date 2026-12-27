<?php

declare(strict_types=1);

namespace App\GitHub;

// Kết quả của một lần chạy lệnh GitHub CLI (`gh`).
final class GhResult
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
