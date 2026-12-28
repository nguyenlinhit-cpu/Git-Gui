<?php

declare(strict_types=1);

namespace App\GitHub;

final class GetGitHubRepositoryOptions
{
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    public function run(): array
    {
        $token = $this->store->loadToken();
        if ($token === null) throw new GitHubException('Chưa đăng nhập GitHub.', 401);
        $get = $token === 'gh-cli'
            ? ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->apiGetJson(...)
            : fn (string $endpoint): array => $this->client->getJson($token, $endpoint);
        return ['gitignores' => $get('gitignore/templates'), 'licenses' => $get('licenses?per_page=100')];
    }
}
