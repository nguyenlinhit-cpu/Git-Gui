<?php

declare(strict_types=1);
namespace Tests\GitHubDiscovery;
use App\GitHub\Discovery\DiscoveryRepository;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Auth\GitHubSessionStore;

trait DiscoveryFixture
{
    private string $directory;
    private GitHubSessionStore $store;
    private DiscoveryRepository $repository;
    private array $responses = [];
    private array $requests = [];
    private int $status = 200;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/github-discovery-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        $this->store = new GitHubSessionStore($this->directory . '/session.json');
        $this->store->save('test-token', ['login' => 'viewer'], '2026-12-28');
        $client = new GitHubApiClient(function ($url, $headers, $method, $body): array {
            self::assertContains('Authorization: Bearer test-token', $headers);
            self::assertSame('GET', $method);
            self::assertNull($body);
            $path = parse_url($url, PHP_URL_PATH);
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            $this->requests[] = ['path' => $path, 'query' => $query];
            self::assertArrayHasKey($path, $this->responses);
            return ['status' => $this->status, 'body' => json_encode($this->responses[$path])];
        });
        $this->repository = new DiscoveryRepository($client, $this->store);
        $this->responses = [
            '/users/octocat' => ['login' => 'octocat', 'name' => '<script>name</script>', 'bio' => 'Hello', 'type' => 'User', 'public_repos' => 31, 'followers' => 42, 'email' => null],
            '/users/octocat/repos' => [$this->repo()],
            '/repos/octocat/Hello-World' => $this->repo(),
            '/search/repositories' => ['items' => [$this->repo()]],
            '/search/users' => ['items' => [['login' => 'octocat', 'type' => 'User']]],
        ];
    }

    private function repo(): array
    {
        return ['name' => 'Hello-World', 'full_name' => 'octocat/Hello-World', 'description' => '<b>repo</b>', 'language' => 'PHP', 'default_branch' => 'main', 'stargazers_count' => 3, 'private' => false];
    }

    protected function tearDown(): void
    {
        if (is_file($this->store->path())) unlink($this->store->path());
        rmdir($this->directory);
    }
}
