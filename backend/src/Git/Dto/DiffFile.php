<?php

declare(strict_types=1);

namespace App\Git\Dto;

// Thông tin tóm tắt của một file trong output unified diff.
final class DiffFile
{
    /**
     * @param list<array{header: string, oldStart: int, oldLines: int, newStart: int, newLines: int}> $hunks
     */
    public function __construct(
        public readonly string $path,
        public readonly ?string $oldPath,
        public readonly ?string $newPath,
        public readonly int $additions,
        public readonly int $deletions,
        public readonly array $hunks,
    ) {
    }

    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'oldPath' => $this->oldPath,
            'newPath' => $this->newPath,
            'additions' => $this->additions,
            'deletions' => $this->deletions,
            'hunks' => $this->hunks,
        ];
    }
}
