<?php

declare(strict_types=1);
namespace App\GitHub\History;

use App\GitHub\Branches\BranchRepository;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class ListCommits
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    public function run(string $owner, string $repo, string $ref, string $path = '', int $page = 1, array $filters = []): array
    {
        BranchRepository::validateName($ref);
        if ($page < 1 || $page > 10000 || strlen($path) > 4096 || preg_match('/[\x00-\x1f\x7f\\\\]/u', $path) !== 0
            || str_starts_with($path, '/') || array_intersect(explode('/', $path), ['.', '..'])) {
            throw new GitHubException('Đường dẫn hoặc trang lịch sử commit không hợp lệ.', 400);
        }
        $query = ['sha' => $ref, 'path' => $path, 'page' => $page, 'per_page' => 30];
        $author = $filters['author'] ?? '';
        if (!is_string($author) || strlen($author) > 100 || ($author !== '' && !preg_match('/\A[a-z0-9][a-z0-9-]*(?:\[bot\])?\z/i', $author))) throw new GitHubException('Tài khoản lọc commit không hợp lệ.', 400);
        if ($author !== '') $query['author'] = $author;
        foreach (['since', 'until'] as $field) {
            $value = $filters[$field] ?? '';
            if (!is_string($value)) throw new GitHubException('Mốc thời gian lọc commit không hợp lệ.', 400);
            if ($value === '') continue;
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));
            if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $value) throw new GitHubException('Mốc thời gian lọc commit không hợp lệ.', 400);
            $query[$field] = $value;
        }
        if (isset($query['since'], $query['until']) && $query['since'] > $query['until']) throw new GitHubException('Ngày bắt đầu phải trước ngày kết thúc.', 400);
        $scope = $this->access->open($owner, $repo);
        try {
            if ($page === 1 && !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $ref)) {
                $anchor = $this->access->get($scope, 'commits/' . rawurlencode($ref) . '?per_page=1');
                $query['sha'] = CommitData::normalize($anchor)['sha'];
            }
            $items = $this->access->get($scope, 'commits?' . http_build_query($query));
        } catch (GitHubException $error) {
            if ($error->status !== 502 || !str_contains($error->getMessage(), 'Git Repository is empty') || ($scope['metadata']['size'] ?? null) !== 0) throw $error;
            return ['items' => [], 'hasNext' => false, 'ref' => $ref];
        }
        if (!array_is_list($items)) throw new GitHubException('GitHub trả về danh sách commit không hợp lệ.', 502);
        $commits = array_map(CommitData::normalize(...), $items);
        return ['items' => $commits, 'hasNext' => count($items) === 30, 'ref' => $query['sha']];
    }
}
