<?php

declare(strict_types=1);
namespace Tests\GitHubHistory;
require_once __DIR__ . '/../GitHubIssues/IssueFixture.php';

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\GitHubException;
use App\GitHub\History\ListCommits;
use App\GitHub\Repository\RepositoryAccess;
use PHPUnit\Framework\TestCase;
use Tests\GitHubIssues\IssueFixture;

final class ListCommitsTest extends TestCase
{
    use IssueFixture;
    private array $commitItems = [];
    private array $commitQueries = [];
    private int $commitFailure = 0;
    private array $anchorRefs = [];

    private function service(): ListCommits
    {
        $client = new GitHubApiClient(function (string $url, array $headers, string $method): array {
            self::assertSame('GET', $method);self::assertContains('Authorization: Bearer test-token', $headers);
            if (parse_url($url, PHP_URL_PATH) === '/repos/owner/repo') return $this->response($this->metadata);
            if (str_starts_with(parse_url($url, PHP_URL_PATH), '/repos/owner/repo/commits/')) {
                $this->anchorRefs[] = rawurldecode(substr(parse_url($url, PHP_URL_PATH), strlen('/repos/owner/repo/commits/')));
                return $this->response(['sha' => str_repeat('f', 40), 'commit' => ['message' => 'Merge at branch head']]);
            }
            self::assertSame('/repos/owner/repo/commits', parse_url($url, PHP_URL_PATH));
            parse_str(parse_url($url, PHP_URL_QUERY), $query);$this->commitQueries[] = $query;
            if ($this->commitFailure) return $this->response(['message' => $this->commitFailure === 409 ? 'Git Repository is empty' : 'History refused'], $this->commitFailure);
            return $this->response(array_is_list($this->commitItems) ? array_slice($this->commitItems, ((int) $query['page'] - 1) * 30, 30) : $this->commitItems);
        });
        return new ListCommits($this->access = new RepositoryAccess($client, $this->store));
    }
    public function testBranchPathAndPaginationWithSnapshot(): void
    {
        $this->commitItems = array_fill(0, 31, ['sha' => str_repeat('a', 40), 'commit' => ['message' => "Subject\n\nBody", 'author' => ['name' => 'Author', 'date' => '2026-12-28T01:00:00Z']]]);
        $service = $this->service();$first = $service->run('owner', 'repo', 'UX/UI-trí', 'thư mục/file.php');
        self::assertCount(30, $first['items']);self::assertTrue($first['hasNext']);self::assertSame(str_repeat('f', 40), $first['ref']);
        self::assertSame('UX/UI-trí', $this->anchorRefs[0]);self::assertSame(str_repeat('f', 40), $this->commitQueries[0]['sha']);self::assertSame('thư mục/file.php', $this->commitQueries[0]['path']);
        self::assertSame("Subject\n\nBody", $first['items'][0]['message']);
        $second = $service->run('owner', 'repo', $first['ref'], 'thư mục/file.php', 2);
        self::assertCount(1, $second['items']);self::assertFalse($second['hasNext']);self::assertSame('2', $this->commitQueries[1]['page']);
        self::assertStringNotContainsString('test-token', json_encode($first));
    }
    public function testInvalidInputRejected(): void
    {
        $service = $this->service();
        foreach ([['bad..branch', '', 1], ['main', '../secret', 1], ['main', '/secret', 1], ['main', "bad\0path", 1], ['main', '', 0]] as [$ref, $path, $page]) {
            try {$service->run('owner', 'repo', $ref, $path, $page);self::fail('Invalid history input accepted');}
            catch (GitHubException $error) {self::assertSame(400, $error->status);}
        }
        self::assertSame([], $this->commitQueries);
    }
    public function testMalformedResponsesAndFailuresAreReported(): void
    {
        $service = $this->service();
        foreach ([['message' => 'Not a list'], [['sha' => 'invalid', 'commit' => ['message' => 'bad']]]] as $items) {
            $this->commitItems = $items;
            try {$service->run('owner', 'repo', 'main');self::fail('Malformed history accepted');}
            catch (GitHubException $error) {self::assertSame(502, $error->status);}
        }
        $this->commitFailure = 403;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(403);$service->run('owner', 'repo', 'main');
    }
    public function testEmptyAndDeletedCommitAuthor(): void
    {
        $service = $this->service();self::assertSame([], $service->run('owner', 'repo', 'main')['items']);
        $this->commitItems = [['sha' => str_repeat('b', 64), 'commit' => ['message' => 'No author', 'author' => null]]];
        self::assertSame('', $service->run('owner', 'repo', 'main')['items'][0]['author']);
        $this->metadata['size'] = 0;$this->commitFailure = 409;
        self::assertSame([], $service->run('owner', 'repo', 'main')['items']);
        $this->metadata['size'] = 10;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(502);$service->run('owner', 'repo', 'main');
    }
    public function testControllerRouteAndReadOnlyMethod(): void
    {
        $this->service();
        self::assertSame('githubCommits', \App\Http\ApiController::ROUTES['/api/github/commits']);
        foreach (['GET', 'POST'] as $method) {
            $controller = new \App\Http\ApiController(new \App\Http\Request(['REQUEST_METHOD' => $method], ['owner' => 'owner', 'repo' => 'repo', 'ref' => 'main']),
                new \App\Machine\Directories\PathGuard([$this->directory]), new \App\Git\GitLocator([]), new \App\Git\GitRunner('git'), $this->directory, githubRepositoryAccess: $this->access);
            if ($method === 'GET') self::assertSame([], $controller->githubCommits()['items']);
            else {
                try {$controller->githubCommits();self::fail('POST accepted');}
                catch (\App\Http\HttpException $error) {self::assertSame(405, $error->status);}
            }
        }
    }
    public function testAuthorAndDateFiltersAreSentToGitHub(): void
    {
        $filters = ['author' => 'github-actions[bot]', 'since' => '2026-12-01T00:00:00Z', 'until' => '2026-12-28T23:59:59Z'];
        $this->service()->run('owner', 'repo', 'main', '', 1, $filters);
        foreach ($filters as $key => $value) self::assertSame($value, $this->commitQueries[0][$key]);
    }
    public function testMalformedAuthorDatesAndReversedDatesAreRejected(): void
    {
        foreach ([['author' => 'bad user'], ['author' => []], ['since' => '2026-02-30T00:00:00Z'], ['until' => 'not-a-date'], ['since' => '2026-12-28T00:00:00Z', 'until' => '2026-12-01T00:00:00Z']] as $filters) {
            try {$this->service()->run('owner', 'repo', 'main', '', 1, $filters);self::fail('Invalid filter accepted');}
            catch (GitHubException $error) {self::assertSame(400, $error->status);}
        }
        self::assertSame([], $this->commitQueries);
    }
    public function testMissingAuthentication(): void
    {
        $this->store->clear();$this->expectException(GitHubException::class);$this->expectExceptionCode(401);
        $this->service()->run('owner', 'repo', 'main');
    }
}
