<?php

declare(strict_types=1);

namespace App\Git\Dto;

// Một dòng kết quả `git blame --line-porcelain`.
final class BlameLine
{
    public function __construct(
        public readonly string $hash,
        public readonly int $originalLine,
        public readonly int $finalLine,
        public readonly string $author,
        public readonly string $email,
        public readonly int $authorTime,
        public readonly string $summary,
        public readonly string $content,
        public readonly bool $boundary,
    ) {
    }

    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'shortHash' => substr($this->hash, 0, 7),
            'originalLine' => $this->originalLine,
            'finalLine' => $this->finalLine,
            'author' => $this->author,
            'email' => $this->email,
            'authorTime' => $this->authorTime,
            'authorDate' => gmdate('c', $this->authorTime),
            'summary' => $this->summary,
            'content' => $this->content,
            'boundary' => $this->boundary,
        ];
    }
}
