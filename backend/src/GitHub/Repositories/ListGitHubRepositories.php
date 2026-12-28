<?php

declare(strict_types=1);

namespace App\GitHub\Repositories;

use App\GitHub\GitHubApiClient;
use App\GitHub\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\GitHubSessionStore;

/**
 * Lấy danh sách repository GitHub của tài khoản đã đăng nhập trong Git GUI.
 */
final class ListGitHubRepositories
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;
    private readonly GitHubApiClient $api;

    public function __construct(
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
        ?GitHubApiClient $api = null,
    ) {
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
        $this->api = $api ?? new GitHubApiClient();
    }

    /**
     * @return list<array{
     *   nameWithOwner: string,
     *   description: string,
     *   url: string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   defaultBranch: ?string,
     *   updatedAt: ?string
     * }>
     */
    public function run(int $limit = 30): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new GitHubException('Số lượng repository (limit) phải từ 1 đến 100.', 400);
        }

        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Bạn cần đăng nhập GitHub trước khi xem danh sách repository.', 401);
        }

        if ($token === 'gh-cli') {
            if (!$this->cli->isAuthenticated()) {
                throw new GitHubException('Phiên GitHub CLI không còn hiệu lực. Hãy đăng nhập lại.', 401);
            }
            $res = $this->cli->run([
                'repo',
                'list',
                '--limit',
                (string) $limit,
                '--json',
                'nameWithOwner,description,url,isPrivate,isFork,updatedAt,defaultBranchRef',
            ]);
            if ($res['exitCode'] !== 0) {
                $err = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
                throw new GitHubException($err !== '' ? $err : 'Không lấy được danh sách repository từ GitHub CLI.', 502);
            }

            return self::parseCliJson($res['stdout']);
        }

        $items = $this->api->requestJson(
            'GET',
            "/user/repos?sort=updated&per_page={$limit}&affiliation=owner,collaborator,organization_member",
            $token,
        );

        return self::parseApiItems($items);
    }

    /**
     * @return list<array{
     *   nameWithOwner: string,
     *   description: string,
     *   url: string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   defaultBranch: ?string,
     *   updatedAt: ?string
     * }>
     */
    public static function parseCliJson(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new GitHubException('Dữ liệu danh sách repository từ GitHub CLI không hợp lệ.', 502);
        }

        $repos = [];
        foreach ($decoded as $item) {
            if (!is_array($item) || !is_string($item['nameWithOwner'] ?? null) || !is_string($item['url'] ?? null)) {
                continue;
            }
            $defaultBranch = null;
            if (isset($item['defaultBranchRef']['name']) && is_string($item['defaultBranchRef']['name'])) {
                $defaultBranch = $item['defaultBranchRef']['name'];
            }
            $repos[] = [
                'nameWithOwner' => $item['nameWithOwner'],
                'description' => is_string($item['description'] ?? null) ? $item['description'] : '',
                'url' => $item['url'],
                'isPrivate' => (bool) ($item['isPrivate'] ?? false),
                'isFork' => (bool) ($item['isFork'] ?? false),
                'defaultBranch' => $defaultBranch,
                'updatedAt' => is_string($item['updatedAt'] ?? null) ? $item['updatedAt'] : null,
            ];
        }

        return $repos;
    }

    /**
     * @param array<mixed> $items
     * @return list<array{
     *   nameWithOwner: string,
     *   description: string,
     *   url: string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   defaultBranch: ?string,
     *   updatedAt: ?string
     * }>
     */
    public static function parseApiItems(array $items): array
    {
        $repos = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['full_name'] ?? null) || !is_string($item['html_url'] ?? null)) {
                continue;
            }
            $repos[] = [
                'nameWithOwner' => $item['full_name'],
                'description' => is_string($item['description'] ?? null) ? $item['description'] : '',
                'url' => $item['html_url'],
                'isPrivate' => (bool) ($item['private'] ?? false),
                'isFork' => (bool) ($item['fork'] ?? false),
                'defaultBranch' => is_string($item['default_branch'] ?? null) ? $item['default_branch'] : null,
                'updatedAt' => is_string($item['updated_at'] ?? null) ? $item['updated_at'] : null,
            ];
        }

        return $repos;
    }
}
