<?php

declare(strict_types=1);
namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetCommit
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function run(string $owner, string $repo, string $sha, int $page = 1): array
    {
        CommitData::sha($sha);
        if ($page < 1 || $page > 30) throw new GitHubException('Trang tệp commit không hợp lệ.', 400);
        $scope = $this->access->open($owner, $repo);
        $data = $this->access->get($scope, 'commits/' . $sha . '?per_page=100&page=' . $page);
        $commit = CommitData::normalize($data);
        if (strcasecmp($commit['sha'], $sha) !== 0 || !is_array($data['files'] ?? null) || !array_is_list($data['files'])) throw new GitHubException('GitHub trả về chi tiết commit không hợp lệ.', 502);
        $files = [];
        foreach ($data['files'] as $file) {
            if (!is_string($file['filename'] ?? null) || !is_string($file['status'] ?? null)) throw new GitHubException('GitHub trả về tệp commit thiếu đường dẫn hoặc trạng thái.', 502);
            $files[] = ['path' => $file['filename'], 'oldPath' => is_string($file['previous_filename'] ?? null) ? $file['previous_filename'] : $file['filename'],
                'newPath' => $file['status'] === 'removed' ? null : $file['filename'], 'status' => $file['status'],
                'additions' => (int) ($file['additions'] ?? 0), 'deletions' => (int) ($file['deletions'] ?? 0),
                'patch' => is_string($file['patch'] ?? null) ? $file['patch'] : null];
        }
        return ['commit' => $commit, 'files' => $files, 'hasNext' => count($files) === 100 && $page < 30, 'limited' => count($files) === 100 && $page === 30];
    }
}
