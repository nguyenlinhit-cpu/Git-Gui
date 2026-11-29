<?php

declare(strict_types=1);

namespace App\Git\Dto;

// Một dòng trong output --porcelain của `git status`.
final class StatusEntry
{
    public function __construct(
        public readonly string $index,
        public readonly string $worktree,
        public readonly string $path,
        public readonly ?string $oldPath = null,
    ) {
    }

    public function isStaged(): bool
    {
        return !in_array($this->index, [' ', '?', '!'], true);
    }

    public function isUnstaged(): bool
    {
        return !in_array($this->worktree, [' ', '?', '!'], true);
    }

    public function isUntracked(): bool
    {
        return $this->index === '?' && $this->worktree === '?';
    }

    public function isConflicted(): bool
    {
        return in_array($this->index . $this->worktree, [
            'DD', 'AU', 'UD', 'UA', 'DU', 'AA', 'UU',
        ], true);
    }

    public function toArray(): array
    {
        return [
            'index' => $this->index,
            'worktree' => $this->worktree,
            'path' => $this->path,
            'oldPath' => $this->oldPath,
            'staged' => $this->isStaged(),
            'unstaged' => $this->isUnstaged(),
            'untracked' => $this->isUntracked(),
            'conflicted' => $this->isConflicted(),
        ];
    }
}
