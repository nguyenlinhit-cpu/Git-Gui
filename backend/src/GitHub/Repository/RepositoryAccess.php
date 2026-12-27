<?php

declare(strict_types=1);
namespace App\GitHub\Repository;

use App\GitHub\GitHubApiClient;
use App\GitHub\GitHubCliClient;
use App\GitHub\GitHubSessionStore;
use App\GitHub\GitHubException;

final class RepositoryAccess
{
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    public function open(string $owner, string $repo, bool $write = false): array
    {
        if (!preg_match('/\A[A-Za-z0-9-]+\z/', $owner) || !preg_match('/\A[A-Za-z0-9_.-]+\z/', $repo) || in_array($repo, ['.', '..'], true)) {
            throw new GitHubException('Tài khoản hoặc tên repo không hợp lệ.', 400);
        }
        $token = $this->store->loadToken();
        if ($token === 'gh-cli') $token = ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->readAuthToken();
        if (!$token) throw new GitHubException('Hãy đăng nhập lại GitHub.', 401);
        $path = 'repos/' . rawurlencode($owner) . '/' . rawurlencode($repo);
        $metadata = $this->client->getJson($token, $path, '2026-03-10');
        $archived = !empty($metadata['archived']);
        $canWrite = (!empty($metadata['permissions']['push']) || !empty($metadata['permissions']['admin'])) && !$archived;
        if ($write && !$canWrite) throw new GitHubException('Không có quyền ghi hoặc repository đang được lưu trữ (archived).', 403);
        return ['path' => $path, 'token' => $token, 'metadata' => $metadata, 'canWrite' => $canWrite,
            'canManageIssues' => $canWrite || (!$archived && !empty($metadata['permissions']['triage'])),
            'viewer' => $this->store->loadPublic()['user']['login'] ?? '', 'owner' => $owner, 'repo' => $repo];
    }

    public function get(array $scope, string $suffix): array
    {
        return $this->client->getJson($scope['token'], $scope['path'] . ($suffix === '' ? '' : '/' . $suffix), '2026-03-10');
    }

    public function all(array $scope, string $suffix): array
    {
        $result = [];
        for ($page = 1; ; $page++) {
            $items = $this->get($scope, $suffix . (str_contains($suffix, '?') ? '&' : '?') . 'per_page=100&page=' . $page);
            if (!array_is_list($items)) throw new GitHubException('GitHub trả về danh sách không hợp lệ.', 502);
            array_push($result, ...$items);
            if (count($items) < 100) return $result;
        }
    }

    public function write(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        if (empty($scope['canWrite'])) throw new GitHubException('Không có quyền ghi repository.', 403);
        return $this->mutate($scope, $suffix, $method, $payload);
    }

    public function mutate(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        if (!empty($scope['metadata']['archived'])) throw new GitHubException('Repository đang được lưu trữ (archived).', 403);
        $result = $this->client->mutateJson($scope['token'], $scope['path'] . ($suffix === '' ? '' : '/' . $suffix), $method, $payload);
        error_log('Git GUI: GitHub repository operation completed (' . $method . ').');
        return $result;
    }

    public function searchIssues(array $scope, string $query, int $page, int $perPage = 30, string $sort = 'created', string $order = 'desc'): array
    {
        return $this->client->getJson($scope['token'], 'search/issues?' . http_build_query(['q' => $query,
            'sort' => $sort, 'order' => $order, 'page' => $page, 'per_page' => $perPage]), '2026-03-10');
    }

    public function markdown(array $scope, string $text): string
    {
        return $this->client->renderMarkdown($scope['token'], $text, $scope['owner'] . '/' . $scope['repo']);
    }
}
