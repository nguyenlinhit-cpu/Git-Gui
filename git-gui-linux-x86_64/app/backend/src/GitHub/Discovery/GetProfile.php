<?php

declare(strict_types=1);
namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;
use App\GitHub\ListGitHubRepositories;

final class GetProfile
{
    public function __construct(private readonly DiscoveryRepository $repository = new DiscoveryRepository()) {}

    public function run(string $login, int $page = 1): array
    {
        if (!ParseSearch::login($login) || $page < 1 || $page > 10000) throw new GitHubException('Username hoặc trang danh sách repo không hợp lệ.', 400);
        $user = DiscoveryRepository::user($this->repository->get('users/' . rawurlencode($login)));
        $type = $user['type'] === 'Organization' ? 'orgs/' : 'users/';
        $repos = $this->repository->get($type . rawurlencode($user['login']) . '/repos?' . http_build_query(['type' => $type === 'orgs/' ? 'public' : 'owner', 'sort' => 'updated', 'direction' => 'desc', 'per_page' => 30, 'page' => $page]));
        if (!array_is_list($repos)) throw new GitHubException('GitHub trả về danh sách repo không hợp lệ.', 502);
        foreach ($repos as $repo) if (!is_array($repo)) throw new GitHubException('GitHub trả về repository không hợp lệ.', 502);
        return ['user' => $user, 'repos' => ListGitHubRepositories::format($repos), 'nextPage' => count($repos) === 30 ? $page + 1 : null];
    }
}
