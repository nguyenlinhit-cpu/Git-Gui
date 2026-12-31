<?php

declare(strict_types=1);
namespace Tests\GitHubIssues;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Repository\RepositoryAccess;
use App\GitHub\Issues\IssueRepository;

trait IssueFixture
{
    private string $directory;
    private GitHubSessionStore $store;
    private RepositoryAccess $access;
    private IssueRepository $repository;
    private array $metadata;
    private array $labels;
    private array $issues;
    private array $requests = [];
    private array $writes = [];
    private int $failure = 0;
    private bool $typesAvailable = true;
    private bool $statusesAvailable = true;
    private array $extraSearch = [];
    private array $timeline = [];
    private int $timelineFailure = 0;
    private array $comments = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/github-issues-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        $this->store = new GitHubSessionStore($this->directory . '/session.json');
        $this->store->save('test-token', ['login' => 'viewer', 'name' => 'Test', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-28');
        $this->metadata = ['default_branch' => 'main', 'permissions' => ['push' => true, 'admin' => false], 'has_issues' => true, 'archived' => false];
        $this->labels = ['bug' => ['name' => 'bug', 'color' => 'd73a4a', 'description' => 'A bug', 'archived_at' => null],
            'old' => ['name' => 'old', 'color' => 'ffffff', 'description' => 'Archived', 'archived_at' => '2026-01-01']];
        $this->issues = [1 => $this->issue(1, 'Open issue', 'viewer'), 2 => $this->issue(2, 'Closed issue', 'other', 'closed')];
        $client = new GitHubApiClient(function (string $url, array $headers, string $method, ?string $body): array {
            self::assertContains('Authorization: Bearer test-token', $headers);
            $path = parse_url($url, PHP_URL_PATH);
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            $payload = $body === null ? [] : json_decode($body, true);
            $this->requests[] = ['path' => $path, 'method' => $method, 'query' => $query, 'payload' => $payload];
            if ($method !== 'GET') {
                $this->writes[] = end($this->requests);
                if ($this->failure) return ['status' => $this->failure, 'body' => '{"message":"Operation refused"}'];
            }
            if ($path === '/repos/owner/repo' && $method === 'GET') return $this->response($this->metadata);
            if ($path === '/search/issues') {
                preg_match('/state:(open|closed)/', $query['q'], $match);
                $items = array_values(array_filter($this->issues, static fn ($issue) => $issue['state'] === ($match[1] ?? 'open')));
                array_push($items, ...$this->extraSearch);
                return $this->response(['items' => array_slice($items, (((int) ($query['page'] ?? 1)) - 1) * (int) $query['per_page'], (int) $query['per_page']), 'total_count' => count($items)]);
            }
            if ($path === '/markdown') return ['status' => 200, 'body' => '<p><strong>Preview</strong></p>'];
            $suffix = substr($path, strlen('/repos/owner/repo/'));
            if ($suffix === 'planning-statuses') return $this->statusesAvailable ? $this->response(array_map(static fn ($name) => ['name' => $name], ['Backlog', 'Todo', 'In progress', 'In review', 'Done', 'Not planned', 'Duplicate'])) : $this->response(['message' => 'Not found'], 404);
            if (preg_match('~^issues/(\d+)/timeline$~', $suffix)) {
                if ($this->timelineFailure) return $this->response(['message' => 'Timeline refused'], $this->timelineFailure);
                return $this->response(array_is_list($this->timeline) ? array_slice($this->timeline, (((int) ($query['page'] ?? 1)) - 1) * 50, 50) : $this->timeline);
            }
            if (preg_match('~^issues/(\d+)/comments$~', $suffix, $match) && $method === 'POST') {
                $comment = ['id' => count($this->comments) + 1, 'body' => $payload['body']];
                $this->comments[] = $comment;
                return $this->response($comment, 201);
            }
            if ($suffix === 'assignees') return $this->response([['login' => 'viewer'], ['login' => 'other']]);
            if ($suffix === 'issue-types') return $this->typesAvailable ? $this->response([['name' => 'Task', 'description' => 'Work', 'is_enabled' => true], ['name' => 'Bug', 'is_enabled' => true]]) : $this->response(['message' => 'Not found'], 404);
            if ($suffix === 'labels' && $method === 'GET') return $this->response(array_slice(array_values($this->labels), (((int) ($query['page'] ?? 1)) - 1) * 100, 100));
            if ($suffix === 'issues' && $method === 'POST') {
                $number = max(array_keys($this->issues)) + 1;
                $item = $this->issue($number, $payload['title'], 'viewer');
                $item = $this->applyIssue($item, $payload);
                $this->issues[$number] = $item;
                return $this->response($item, 201);
            }
            if (preg_match('~^issues/(\d+)$~', $suffix, $match)) {
                $number = (int) $match[1];
                if (!isset($this->issues[$number])) return $this->response([], 404);
                if ($method === 'PATCH') $this->issues[$number] = $this->applyIssue($this->issues[$number], $payload);
                return $this->response($this->issues[$number]);
            }
            if ($suffix === 'labels' && $method === 'POST') {
                if (isset($this->labels[$payload['name']])) return $this->response(['message' => 'Already exists'], 422);
                $item = $payload + ['archived_at' => null];
                $this->labels[$item['name']] = $item;
                return $this->response($item, 201);
            }
            if (str_starts_with($suffix, 'labels/')) {
                $name = rawurldecode(substr($suffix, 7));
                if (!isset($this->labels[$name])) return $this->response([], 404);
                if ($method === 'PATCH') {
                    $item = $this->labels[$name]; unset($this->labels[$name]);
                    $item['name'] = $payload['new_name']; $item['color'] = $payload['color']; $item['description'] = $payload['description'];
                    $item['archived_at'] = $payload['archived'] ? '2026-12-28' : null;
                    $this->labels[$item['name']] = $item;
                    return $this->response($item);
                }
                if ($method === 'DELETE') {unset($this->labels[$name]);return ['status' => 204, 'body' => ''];}
            }
            self::fail('Unexpected GitHub request: ' . $method . ' ' . $path);
        });
        $this->access = new RepositoryAccess($client, $this->store);
        $this->repository = new IssueRepository($this->access);
    }
    private function issue(int $number, string $title, string $author, string $state = 'open'): array
    {
        return ['id' => 1000 + $number, 'number' => $number, 'title' => $title, 'body' => 'Description', 'state' => $state, 'user' => ['login' => $author],
            'labels' => [], 'assignees' => [], 'type' => null, 'comments' => 0, 'repository_url' => 'https://api.github.com/repos/owner/repo', 'html_url' => 'https://github.com/owner/repo/issues/' . $number];
    }
    private function applyIssue(array $item, array $payload): array
    {
        foreach (['title', 'body', 'state', 'state_reason'] as $field) if (array_key_exists($field, $payload)) $item[$field] = $payload[$field];
        if (array_key_exists('labels', $payload)) $item['labels'] = array_map(fn ($name) => $this->labels[$name], $payload['labels']);
        if (array_key_exists('assignees', $payload)) $item['assignees'] = array_map(static fn ($login) => ['login' => $login], $payload['assignees']);
        if (array_key_exists('status', $payload)) $item['status'] = ['name' => $payload['status']];
        if (array_key_exists('type', $payload)) $item['type'] = $payload['type'] === null ? null : ['name' => $payload['type']];
        return $item;
    }
    private function response(array $data, int $status = 200): array {return ['status' => $status, 'body' => json_encode($data, JSON_THROW_ON_ERROR)];}
    protected function tearDown(): void
    {
        if (is_file($this->store->path())) unlink($this->store->path());
        rmdir($this->directory);
    }
}
