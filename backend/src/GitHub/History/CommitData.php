<?php

declare(strict_types=1);
namespace App\GitHub\History;
use App\GitHub\GitHubException;

final class CommitData
{
    public static function sha(string $sha): string
    {
        if (!preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $sha)) throw new GitHubException('SHA commit không hợp lệ.', 400);
        return $sha;
    }
    public static function normalize(mixed $item): array
    {
        if (!is_array($item) || !is_string($item['sha'] ?? null) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $item['sha'])
            || !is_string($item['commit']['message'] ?? null)) throw new GitHubException('GitHub trả về commit thiếu SHA hoặc nội dung.', 502);
        $author = $item['commit']['author'] ?? [];
        $committer = $item['commit']['committer'] ?? [];
        return ['sha' => $item['sha'], 'message' => $item['commit']['message'],
            'author' => is_string($author['name'] ?? null) ? $author['name'] : '',
            'login' => is_string($item['author']['login'] ?? null) ? $item['author']['login'] : '',
            'avatarUrl' => is_string($item['author']['avatar_url'] ?? null) ? $item['author']['avatar_url'] : '',
            'committer' => is_string($committer['name'] ?? null) ? $committer['name'] : '',
            'date' => is_string($committer['date'] ?? null) ? $committer['date'] : (is_string($author['date'] ?? null) ? $author['date'] : ''),
            'verified' => ($item['commit']['verification']['verified'] ?? false) === true,
            'verificationReason' => is_string($item['commit']['verification']['reason'] ?? null) ? $item['commit']['verification']['reason'] : 'unknown'];
    }
}
