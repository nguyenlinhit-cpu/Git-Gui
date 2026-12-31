<?php

declare(strict_types=1);

namespace App\GitHub\Repository\DataAccess;

use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;

final class RepositoryGateway
{
    public readonly GitHubApiClient $client;
    public readonly GitHubSessionStore $store;
    public readonly GitHubCliClient $cli;

    public function __construct(
        ?GitHubApiClient $client = null,
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
    ) {
        $this->client = $client ?? new GitHubApiClient();
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
    }

    public function apiGet(string $token, string $endpoint): array
    {
        return $token === 'gh-cli'
            ? $this->cli->apiGetJson($endpoint)
            : $this->client->getJson($token, $endpoint);
    }

    public function requireToken(): string
    {
        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Chưa đăng nhập GitHub. Hãy đăng nhập trước để xem repository.', 401);
        }

        return $token;
    }
}
