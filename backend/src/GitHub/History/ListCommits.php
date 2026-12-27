<?php

declare(strict_types=1);
namespace App\GitHub\History;

use App\GitHub\Branches\BranchRepository;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class ListCommits
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    public function run(string $owner, string $repo, string $ref, string $path = '', int $page = 1): array
    {
        BranchRepository::validateName($ref);
        if ($page < 1 || $page > 10000 || strlen($path) > 4096 || preg_match('/[\x00-\x1f\x7f\\\\]/u', $path) !== 0
            || str_starts_with($path, '/') || array_intersect(explode('/', $path), ['.', '..'])) {
            throw new GitHubException('Đường dẫn hoặc trang lịch sử commit không hợp lệ.', 400);
        }
        $scope = $this->access->open($owner, $repo);
        try {
            $items = $this->access->get($scope, 'commits?' . http_build_query(['sha' => $ref, 'path' => $path, 'page' => $page, 'per_page' => 30]));
        } catch (GitHubException $error) {
            if ($error->status !== 502 || !str_contains($error->getMessage(), 'Git Repository is empty') || ($scope['metadata']['size'] ?? null) !== 0) throw $error;
            return ['items' => [], 'hasNext' => false, 'ref' => $ref];
        }
        if (!array_is_list($items)) throw new GitHubException('GitHub trả về danh sách commit không hợp lệ.', 502);
        $commits = [];
        foreach ($items as $item) {
            if (!is_string($item['sha'] ?? null) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $item['sha'])
                || !is_string($item['commit']['message'] ?? null)) throw new GitHubException('GitHub trả về commit thiếu SHA hoặc nội dung.', 502);
            $commits[] = ['sha' => $item['sha'], 'message' => $item['commit']['message'],
                'author' => is_string($item['commit']['author']['name'] ?? null) ? $item['commit']['author']['name'] : '',
                'date' => is_string($item['commit']['author']['date'] ?? null) ? $item['commit']['author']['date'] : ''];
        }
        return ['items' => $commits, 'hasNext' => count($items) === 30, 'ref' => $page === 1 && $commits ? $commits[0]['sha'] : $ref];
    }
}
