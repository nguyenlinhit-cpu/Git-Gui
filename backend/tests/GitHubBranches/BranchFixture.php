<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\Branches\BranchRepository;

trait BranchFixture
{
    private string $directory;
    private GitHubSessionStore $store;
    private GitHubApiClient $client;
    private array $metadata;
    private array $branches;
    private array $requests;
    private array $writes;
    private int $failure = 0;
    private string $expectedToken = 'test-token';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/github-branches-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        $this->store = new GitHubSessionStore($this->directory . '/session.json');
        $this->store->save('test-token', ['login' => 'owner', 'name' => 'Test', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-28');
        $this->metadata = ['default_branch' => 'main', 'permissions' => ['push' => true, 'admin' => true], 'archived' => false];
        $this->branches = [
            'main' => ['name' => 'main', 'protected' => true, 'commit' => ['sha' => str_repeat('a', 40)]],
            'feature/Trí' => ['name' => 'feature/Trí', 'protected' => false, 'commit' => ['sha' => str_repeat('b', 40)]],
        ];
        $this->requests = $this->writes = [];
        $this->client = new GitHubApiClient(function (string $url, array $headers, string $method, ?string $body): array {
            self::assertContains('Authorization: Bearer ' . $this->expectedToken, $headers);
            $this->requests[] = ['url' => $url, 'method' => $method];
            $path = substr(parse_url($url, PHP_URL_PATH), strlen('/repos/owner/repo'));
            $payload = $body === null ? null : json_decode($body, true);
            if ($method !== 'GET') {
                $this->writes[] = ['path' => $path, 'method' => $method, 'payload' => $payload];
                if ($this->failure) return ['status' => $this->failure, 'body' => json_encode(['message' => 'Operation refused'])];
            }
            if ($method === 'GET' && $path === '') return ['status' => 200, 'body' => json_encode($this->metadata)];
            if ($method === 'PATCH' && $path === '') {
                $this->metadata['default_branch'] = $payload['default_branch'];
                return ['status' => 200, 'body' => json_encode($this->metadata)];
            }
            if ($method === 'GET' && $path === '/branches') {
                parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
                $items = array_slice(array_values($this->branches), (((int) ($query['page'] ?? 1)) - 1) * 100, 100);
                return ['status' => 200, 'body' => json_encode($items)];
            }
            if ($method === 'GET' && str_starts_with($path, '/branches/')) {
                $name = rawurldecode(substr($path, strlen('/branches/')));
                return isset($this->branches[$name]) ? ['status' => 200, 'body' => json_encode($this->branches[$name])] : ['status' => 404, 'body' => '{}'];
            }
            if ($method === 'POST' && $path === '/git/refs') {
                $name = substr($payload['ref'], strlen('refs/heads/'));
                if (isset($this->branches[$name])) return ['status' => 422, 'body' => '{"message":"Reference already exists"}'];
                $this->branches[$name] = ['name' => $name, 'commit' => ['sha' => $payload['sha']], 'protected' => false];
                return ['status' => 201, 'body' => json_encode(['ref' => $payload['ref']])];
            }
            if ($method === 'POST' && $path === '/merges') return ['status' => 201, 'body' => '{"sha":"merged"}'];
            if ($method === 'POST' && preg_match('~^/branches/(.+)/rename$~', $path, $match)) {
                $name = rawurldecode($match[1]);
                if (isset($this->branches[$payload['new_name']])) return ['status' => 422, 'body' => '{"message":"Name already exists"}'];
                $branch = $this->branches[$name];
                unset($this->branches[$name]);
                $branch['name'] = $payload['new_name'];
                $this->branches[$branch['name']] = $branch;
                if ($name === $this->metadata['default_branch']) $this->metadata['default_branch'] = $branch['name'];
                return ['status' => 201, 'body' => json_encode($branch)];
            }
            if ($method === 'DELETE' && str_starts_with($path, '/git/refs/heads/')) {
                unset($this->branches[rawurldecode(substr($path, strlen('/git/refs/heads/')))]);
                return ['status' => 204, 'body' => ''];
            }
            self::fail('Unexpected GitHub request: ' . $method . ' ' . $path);
        });
    }
    private function repository(?GitHubCliClient $cli = null): BranchRepository
    {
        return new BranchRepository($this->client, $this->store, $cli);
    }
    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') as $file) if (is_file($file)) unlink($file);
        rmdir($this->directory);
    }
}
