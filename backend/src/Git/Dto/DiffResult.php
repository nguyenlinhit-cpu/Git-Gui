<?php

declare(strict_types=1);

namespace App\Git\Dto;

// Kết quả `git diff`: giữ raw text để hiển thị và các file đã parse để tóm tắt.
final class DiffResult
{
    /**
     * @param list<DiffFile> $files
     */
    public function __construct(
        public readonly string $raw,
        public readonly array $files,
    ) {
    }

    public function toArray(): array
    {
        return [
            'raw' => $this->raw,
            'files' => array_map(
                static fn (DiffFile $file): array => $file->toArray(),
                $this->files,
            ),
        ];
    }
}
