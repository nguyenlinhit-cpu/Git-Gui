<?php

declare(strict_types=1);

namespace App\GitHub\Repository;

use App\GitHub\GitHubException;

final class RepositoryInput
{
    public static function validateSegment(string $value, string $field): string
    {
        $clean = trim($value);
        if ($clean === '' || $clean === '.' || $clean === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $clean) !== 1) {
            throw new GitHubException("Tham số {$field} không hợp lệ.", 400);
        }

        return $clean;
    }

    public static function validateRef(?string $ref): ?string
    {
        if ($ref === null) {
            return null;
        }
        $clean = trim($ref);
        if ($clean === '') {
            return null;
        }
        if (preg_match('/[\s\x00-\x1f]/', $clean) === 1 || str_contains($clean, '..')) {
            throw new GitHubException('Tên nhánh/tag không hợp lệ.', 400);
        }

        return $clean;
    }

    public static function validatePath(string $path): string
    {
        $clean = trim(str_replace('\\', '/', $path), '/');
        if ($clean === '') {
            return '';
        }
        if (preg_match('/[\x00-\x1f]/', $clean) === 1) {
            throw new GitHubException('Đường dẫn tệp không hợp lệ.', 400);
        }
        // Chặn mọi phân đoạn rỗng (//) hoặc tương đối (., ..) để ngăn nhảy ra ngoài đường dẫn repo.
        foreach (explode('/', $clean) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new GitHubException('Đường dẫn tệp không hợp lệ.', 400);
            }
        }

        return $clean;
    }

    public static function encodeRepoPath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
    public static function buildBranchLabel(string $repo, string $branch): string
    {
        // Thay mọi ký tự cấm đặt tên tệp (/, \, :, *, ?, ", <, >, |, ký tự điều khiển) bằng '-'.
        $cleanBranch = preg_replace('/[\/\\\\:*?"<>|\x00-\x1f]+/', '-', trim($branch));
        $cleanBranch = is_string($cleanBranch) ? trim(preg_replace('/-+/', '-', $cleanBranch) ?? '', " .-\t\r\n") : '';
        if ($cleanBranch === '' || $cleanBranch === '.' || $cleanBranch === '..') {
            $cleanBranch = 'branch';
        }

        return $repo . '-' . $cleanBranch;
    }

}
