<?php

declare(strict_types=1);
namespace Tests\GitHubForks;
use App\GitHub\Forks\ForkRepository;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Repository\RepositoryAccess;

trait ForkFixture
{
    private string $directory;
    private GitHubSessionStore $store;
    private ForkRepository $forks;
    private array $source;
    private array $memberships;
    private array $targets = [];
    private array $requests = [];
    private array $writes = [];
    private array $failures = [];
    private array $overrides = [];
    private string $viewer = 'viewer';
    private bool $ready = false;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/github-forks-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        $this->store = new GitHubSessionStore($this->directory . '/session.json');
        $this->store->save('test-token', ['login' => 'cached-viewer'], '2026-12-28');
        $this->source = ['id' => 10, 'owner' => ['login' => 'source'], 'name' => 'project', 'default_branch' => 'main', 'description' => 'Original', 'private' => false, 'permissions' => ['push' => false, 'admin' => false]];
        $this->memberships = [['state' => 'active', 'organization' => ['login' => 'team']], ['state' => 'pending', 'organization' => ['login' => 'pending']], ['state' => 'active', 'organization' => ['login' => 'source']]];
        $client = new GitHubApiClient(function ($url, $headers, $method, $body): array {
            self::assertContains('Authorization: Bearer test-token', $headers);
            $path = parse_url($url, PHP_URL_PATH);
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            $payload = $body === null ? null : json_decode($body, true);
            $key = $method . ' ' . $path;
            $this->requests[] = ['path' => $path, 'method' => $method, 'payload' => $payload, 'query' => $query];
            if ($method !== 'GET') $this->writes[] = end($this->requests);
            if (isset($this->failures[$key])) return $this->response(['message' => 'Provider refused'], $this->failures[$key]);
            if (isset($this->overrides[$key])) return $this->response($this->overrides[$key], $key === 'POST /repos/source/project/forks' ? 202 : 200);
            if ($key === 'GET /repos/source/project') return $this->response($this->source);
            if ($key === 'GET /user') return $this->response(['login' => $this->viewer]);
            if ($key === 'GET /user/memberships/orgs') {
                self::assertSame('active', $query['state']);
                return $this->response(array_slice($this->memberships, (((int) $query['page']) - 1) * 100, 100));
            }
            if ($key === 'POST /repos/source/project/forks') {
                $owner = $payload['organization'] ?? $this->viewer;
                $target = $this->target($owner, $payload['name']);
                $this->targets[$owner . '/' . $payload['name']] = $target;
                return $this->response($target, 202);
            }
            if (preg_match('~^/repos/([^/]+)/([^/]+)(/git/ref/heads/(.+))?$~', $path, $match)) {
                $targetKey = $match[1] . '/' . $match[2];
                if (!isset($this->targets[$targetKey])) return $this->response(['message' => 'Not Found'], 404);
                if (isset($match[3])) return $this->ready ? $this->response(['object' => ['sha' => str_repeat('a', 40)]]) : $this->response(['message' => 'Not Found'], 404);
                if ($method === 'PATCH') {
                    self::assertSame(['description'], array_keys($payload));
                    $this->targets[$targetKey]['description'] = $payload['description'];
                }
                return $this->response($this->targets[$targetKey]);
            }
            self::fail('Unexpected request: ' . $key);
        });
        $this->forks = new ForkRepository(new RepositoryAccess($client, $this->store), $client);
    }

    private function target(string $owner = 'viewer', string $name = 'project'): array
    {
        return ['id' => 20, 'owner' => ['login' => $owner], 'name' => $name, 'fork' => true, 'parent' => ['id' => 10], 'source' => ['id' => 10], 'default_branch' => 'main', 'description' => 'Original'];
    }

    private function response(array $data, int $status = 200): array
    {
        return ['status' => $status, 'body' => json_encode($data)];
    }

    protected function tearDown(): void
    {
        if (is_file($this->store->path())) unlink($this->store->path());
        rmdir($this->directory);
    }
}
