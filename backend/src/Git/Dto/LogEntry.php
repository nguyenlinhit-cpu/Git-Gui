<?php

declare(strict_types=1);

namespace App\Git\Dto;

// Một commit trong lịch sử `git log`.
final class LogEntry
{
    public function __construct(
        public readonly string $hash,
        public readonly string $shortHash,
        public readonly string $author,
        public readonly string $email,
        public readonly string $date,
        public readonly string $subject,
        public readonly string $body,
    ) {
    }

    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'shortHash' => $this->shortHash,
            'author' => $this->author,
            'email' => $this->email,
            'date' => $this->date,
            'subject' => $this->subject,
            'body' => $this->body,
        ];
    }
}
