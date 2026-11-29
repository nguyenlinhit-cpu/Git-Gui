<?php

declare(strict_types=1);

namespace App\Git\Dto;

// Kết quả đã parse của `git status`, kèm các nhóm path thường dùng.
final class StatusResult
{
    /**
     * @param list<StatusEntry> $entries
     */
    public function __construct(
        public readonly ?string $branch,
        public readonly ?string $upstream,
        public readonly int $ahead,
        public readonly int $behind,
        public readonly array $entries,
    ) {
    }

    /**
     * @return list<string>
     */
    public function paths(bool $staged, bool $unstaged, bool $untracked, bool $conflicted): array
    {
        $paths = [];
        foreach ($this->entries as $entry) {
            $match = ($staged && $entry->isStaged())
                || ($unstaged && $entry->isUnstaged())
                || ($untracked && $entry->isUntracked())
                || ($conflicted && $entry->isConflicted());
            if ($match) {
                $paths[] = $entry->path;
            }
        }

        return $paths;
    }

    public function toArray(): array
    {
        return [
            'branch' => $this->branch,
            'upstream' => $this->upstream,
            'ahead' => $this->ahead,
            'behind' => $this->behind,
            'staged' => $this->paths(true, false, false, false),
            'unstaged' => $this->paths(false, true, false, false),
            'untracked' => $this->paths(false, false, true, false),
            'conflicted' => $this->paths(false, false, false, true),
            'files' => array_map(
                static fn (StatusEntry $entry): array => $entry->toArray(),
                $this->entries,
            ),
        ];
    }
}
