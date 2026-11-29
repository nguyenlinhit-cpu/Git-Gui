<?php

declare(strict_types=1);

namespace App\Git\Dto;

// Kết quả sau khi chạy `git commit`.
final class CommitResult
{
    public function __construct(
        public readonly string $hash,
        public readonly string $shortHash,
        public readonly string $output,
    ) {
    }

    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'shortHash' => $this->shortHash,
            'output' => $this->output,
        ];
    }
}
