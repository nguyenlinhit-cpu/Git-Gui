<?php

declare(strict_types=1);

namespace App\GitHub;

/**
 * Liệt kê danh sách repository của tài khoản GitHub đang đăng nhập và repository được cấp quyền cộng tác.
 */
final class ListGitHubRepositories
{
    private readonly GitHubApiClient $client;
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;

    public function __construct(
        ?GitHubApiClient $client = null,
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
    ) {
        $this->client = $client ?? new GitHubApiClient();
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
    }

    /**
     * @return list<array{
     *     name: string,
     *     fullName: string,
     *     description: ?string,
     *     private: bool,
     *     fork: bool,
     *     language: ?string,
     *     defaultBranch: string,
     *     stars: int,
     *     updatedAt: ?string,
     *     htmlUrl: string,
     *     cloneUrl: string
     * }>
     */
    public function run(int $perPage = 100): array
    {
        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Chưa đăng nhập GitHub. Hãy đăng nhập trước để xem repository.', 401);
        }

        $rawRepos = $token === 'gh-cli'
            ? $this->cli->fetchUserRepos($perPage)
            : $this->client->fetchUserRepos($token, $perPage);

        return self::format($rawRepos);
    }

    public static function format(array $rawRepos): array
    {
        $repos = [];
        foreach ($rawRepos as $item) {
            $name = is_string($item['name'] ?? null) ? trim($item['name']) : '';
            if ($name === '') {
                continue;
            }
            $fullName = is_string($item['full_name'] ?? null) && trim($item['full_name']) !== '' ? trim($item['full_name']) : $name;
            $description = is_string($item['description'] ?? null) && trim($item['description']) !== '' ? trim($item['description']) : null;
            $language = is_string($item['language'] ?? null) && trim($item['language']) !== '' ? trim($item['language']) : null;
            $defaultBranch = is_string($item['default_branch'] ?? null) && trim($item['default_branch']) !== '' ? trim($item['default_branch']) : 'main';
            $updatedAt = is_string($item['pushed_at'] ?? null) && trim($item['pushed_at']) !== ''
                ? trim($item['pushed_at'])
                : (is_string($item['updated_at'] ?? null) && trim($item['updated_at']) !== '' ? trim($item['updated_at']) : null);
            $htmlUrl = is_string($item['html_url'] ?? null) ? trim($item['html_url']) : '';
            $cloneUrl = is_string($item['clone_url'] ?? null) ? trim($item['clone_url']) : ($htmlUrl !== '' ? $htmlUrl . '.git' : '');

            $repos[] = [
                'name' => $name,
                'fullName' => $fullName,
                'description' => $description,
                'private' => !empty($item['private']),
                'fork' => !empty($item['fork']),
                'language' => $language,
                'defaultBranch' => $defaultBranch,
                'stars' => isset($item['stargazers_count']) && is_numeric($item['stargazers_count']) ? (int) $item['stargazers_count'] : 0,
                'updatedAt' => $updatedAt,
                'htmlUrl' => $htmlUrl,
                'cloneUrl' => $cloneUrl,
            ];
        }

        return $repos;
    }
}
