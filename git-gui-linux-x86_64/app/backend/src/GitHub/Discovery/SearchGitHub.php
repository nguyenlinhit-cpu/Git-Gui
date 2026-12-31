<?php

declare(strict_types=1);
namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;
use App\GitHub\ListGitHubRepositories;

final class SearchGitHub
{
    public function __construct(private readonly DiscoveryRepository $repository = new DiscoveryRepository()) {}

    public function run(string $input): array
    {
        $target = (new ParseSearch())->run($input);
        if ($target['kind'] === 'repo') {
            $raw = $this->repository->get('repos/' . rawurlencode($target['owner']) . '/' . rawurlencode($target['repo']));
            $repos = ListGitHubRepositories::format([$raw]);
            if (count($repos) !== 1 || !str_contains($repos[0]['fullName'], '/')) throw new GitHubException('GitHub trả về repository không hợp lệ.', 502);
            return ['repos' => $repos, 'users' => [], 'target' => $target];
        }
        if ($target['kind'] === 'user') return ['repos' => [], 'users' => [DiscoveryRepository::user($this->repository->get('users/' . rawurlencode($target['login'])))], 'target' => $target];
        $query = $target['query'];
        $repos = $this->repository->get('search/repositories?' . http_build_query(['q' => $query . ' in:name', 'per_page' => 6]));
        $users = $this->repository->get('search/users?' . http_build_query(['q' => $query . ' in:login', 'per_page' => 6]));
        foreach ([$repos, $users] as $result) if (!is_array($result['items'] ?? null) || !array_is_list($result['items'])) throw new GitHubException('GitHub trả về gợi ý không hợp lệ.', 502);
        foreach (array_merge($repos['items'], $users['items']) as $item) if (!is_array($item)) throw new GitHubException('GitHub trả về gợi ý không hợp lệ.', 502);
        return ['repos' => ListGitHubRepositories::format($repos['items']), 'users' => array_map(DiscoveryRepository::user(...), $users['items']), 'target' => null,
            'incomplete' => !empty($repos['incomplete_results']) || !empty($users['incomplete_results'])];
    }
}
