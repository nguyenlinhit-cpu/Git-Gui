<?php

declare(strict_types=1);
namespace App\GitHub\Discovery;
use App\GitHub\GitHubApiClient;
use App\GitHub\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\GitHubSessionStore;

final class DiscoveryRepository
{
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    public function get(string $endpoint): array
    {
        $token = $this->store->loadToken();
        if (!$token) throw new GitHubException('Hãy đăng nhập GitHub để tìm repo và tài khoản.', 401);
        try {
            if ($token === 'gh-cli') return ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->apiGetJson($endpoint);
            return $this->client->getJson($token, $endpoint);
        } catch (GitHubException $error) {
            if ($error->status === 404) throw new GitHubException('Không tìm thấy tài khoản/repository hoặc bạn chưa có quyền truy cập.', 404);
            throw $error;
        }
    }

    public static function user(array $raw): array
    {
        $login = $raw['login'] ?? null;
        if (!is_string($login) || !ParseSearch::login($login)) throw new GitHubException('GitHub trả về tài khoản không hợp lệ.', 502);
        $result = ['login' => $login];
        foreach (['name', 'bio', 'location', 'company', 'email', 'type'] as $key) $result[$key] = is_string($raw[$key] ?? null) ? $raw[$key] : '';
        $result['avatarUrl'] = is_string($raw['avatar_url'] ?? null) ? $raw['avatar_url'] : '';
        foreach (['public_repos' => 'publicRepos', 'followers' => 'followers', 'following' => 'following'] as $from => $to) $result[$to] = is_int($raw[$from] ?? null) ? max(0, $raw[$from]) : 0;
        return $result;
    }
}
