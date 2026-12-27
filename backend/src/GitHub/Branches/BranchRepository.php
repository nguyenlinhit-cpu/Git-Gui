<?php

declare(strict_types=1);
namespace App\GitHub\Branches;

use App\GitHub\GitHubApiClient;
use App\GitHub\GitHubCliClient;
use App\GitHub\GitHubSessionStore;
use App\GitHub\GitHubException;

final class BranchRepository
{
    private readonly \App\GitHub\Repository\RepositoryAccess $access;

    public function __construct(
        GitHubApiClient $client = new GitHubApiClient(),
        GitHubSessionStore $store = new GitHubSessionStore(),
        ?GitHubCliClient $cli = null,
    ) {
        $this->access = new \App\GitHub\Repository\RepositoryAccess($client, $store, $cli);
    }

    public function open(string $owner, string $repo, bool $write = false): array
    {
        return $this->access->open($owner, $repo, $write);
    }

    public static function validateName(string $name): string
    {
        if ($name === '' || strlen($name) > 1024 || $name === '@' || str_starts_with($name, '-')
            || preg_match('/[\x00-\x20\x7f~^:?*\[\\\\]/u', $name) !== 0
            || str_contains($name, '..') || str_contains($name, '@{') || str_contains($name, '//')
            || str_starts_with($name, '/') || str_ends_with($name, '/') || str_ends_with($name, '.')) {
            throw new GitHubException('Tên nhánh không hợp lệ. Không dùng khoảng trắng hoặc ký tự đặc biệt của Git.', 400);
        }
        foreach (explode('/', $name) as $part) {
            if (str_starts_with($part, '.') || str_ends_with($part, '.lock')) throw new GitHubException('Tên nhánh không được có phần bắt đầu bằng dấu chấm hoặc kết thúc bằng .lock.', 400);
        }
        return $name;
    }

    public function branch(array $scope, string $name): array
    {
        self::validateName($name);
        $data = $this->get($scope, 'branches/' . rawurlencode($name));
        if (!is_string($data['name'] ?? null) || $data['name'] !== $name
            || !is_string($data['commit']['sha'] ?? null) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $data['commit']['sha'])) {
            throw new GitHubException('GitHub trả về thông tin nhánh không hợp lệ. Hãy tải lại danh sách.', 502);
        }
        return $data;
    }

    public function get(array $scope, string $suffix): array
    {
        return $this->access->get($scope, $suffix);
    }

    public function write(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        return $this->access->write($scope, $suffix, $method, $payload);
    }
}
