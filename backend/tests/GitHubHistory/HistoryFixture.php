<?php

declare(strict_types=1);
namespace Tests\GitHubHistory;
require_once __DIR__ . '/../GitHubIssues/IssueFixture.php';
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Repository\RepositoryAccess;
use Tests\GitHubIssues\IssueFixture;

trait HistoryFixture
{
    use IssueFixture { setUp as private setUpSession; }
    private array $historyBranches = ['main', 'feature/Trí'];
    private array $historyAuthors = ['viewer', 'other'];
    private array $historyCommit;
    private array $historyFiles = [];
    private array $statusRows = [];
    private array $checkRows = [];
    private array $historyFailures = [];
    private array $historyOverrides = [];
    private array $historyRequests = [];

    protected function setUp(): void
    {
        $this->setUpSession();
        $this->historyCommit = ['sha' => str_repeat('a', 40), 'author' => ['login' => 'viewer', 'avatar_url' => 'https://avatars.githubusercontent.com/u/1'],
            'commit' => ['message' => "Title\n\nFull body", 'author' => ['name' => 'Author', 'date' => '2026-12-27T01:00:00Z'],
                'committer' => ['name' => 'Committer', 'date' => '2026-12-28T01:00:00Z'], 'verification' => ['verified' => true, 'reason' => 'valid']]];
        $client = new GitHubApiClient(function (string $url, array $headers, string $method): array {
            self::assertSame('GET', $method);self::assertContains('Authorization: Bearer test-token', $headers);
            $path = parse_url($url, PHP_URL_PATH);parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            if ($path === '/repos/owner/repo') return $this->response($this->metadata);
            $suffix = substr($path, strlen('/repos/owner/repo/'));
            $this->historyRequests[] = ['path' => $suffix, 'query' => $query];
            if (isset($this->historyFailures[$suffix])) return $this->response(['message' => 'Read refused'], $this->historyFailures[$suffix]);
            if (isset($this->historyOverrides[$suffix])) return $this->response($this->historyOverrides[$suffix]);
            $page = (int) ($query['page'] ?? 1);$size = (int) ($query['per_page'] ?? 100);
            if ($suffix === 'branches') return $this->response(array_map(static fn ($name) => ['name' => $name], array_slice($this->historyBranches, ($page - 1) * $size, $size)));
            if ($suffix === 'contributors') return $this->response(array_map(static fn ($login) => ['login' => $login], array_slice($this->historyAuthors, ($page - 1) * $size, $size)));
            if ($suffix === 'commits') return $this->response([$this->historyCommit]);
            if ($suffix === 'commits/' . $this->historyCommit['sha']) return $this->response($this->historyCommit + ['files' => array_slice($this->historyFiles, ($page - 1) * $size, $size)]);
            if (preg_match('~^commits/[^/]+$~', $suffix)) return $this->response($this->historyCommit);
            if (str_ends_with($suffix, '/status')) return $this->response(['statuses' => array_slice($this->statusRows, ($page - 1) * $size, $size), 'total_count' => count($this->statusRows)]);
            if (str_ends_with($suffix, '/check-runs')) return $this->response(['check_runs' => array_slice($this->checkRows, ($page - 1) * $size, $size), 'total_count' => count($this->checkRows)]);
            self::fail('Unexpected history request: ' . $suffix);
        });
        $this->access = new RepositoryAccess($client, $this->store);
    }
}
