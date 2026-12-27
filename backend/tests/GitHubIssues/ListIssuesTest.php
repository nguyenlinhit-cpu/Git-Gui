<?php

declare(strict_types=1);
namespace Tests\GitHubIssues;
require_once __DIR__ . '/IssueFixture.php';
use App\GitHub\Issues\ListIssues;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class ListIssuesTest extends TestCase
{
    use IssueFixture;
    public function testScopedSearchCountsPaginationAndNoPullRequests(): void
    {
        $this->extraSearch = [$this->issue(8, 'Foreign', 'other') + ['pull_request' => ['url' => 'PR']]];
        $foreign = $this->issue(9, 'Wrong repo', 'other'); $foreign['repository_url'] = 'https://api.github.com/repos/owner/other'; $this->extraSearch[] = $foreign;
        $result = (new ListIssues($this->repository))->run('owner', 'repo', 'open', 'a" repo:other/secret', 'bug');
        self::assertCount(1, $result['items']);
        self::assertSame(1, $result['items'][0]['number']);
        self::assertStringContainsString('repo:owner/repo is:issue', $this->requests[1]['query']['q']);
        self::assertStringContainsString('"a  repo:other/secret"', $this->requests[1]['query']['q']);
        self::assertStringContainsString('label:"bug"', $this->requests[1]['query']['q']);
    }
    public function testDisabledIssuesAndInvalidStateAreReported(): void
    {
        $this->metadata['has_issues'] = false;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(410);
        (new ListIssues($this->repository))->run('owner', 'repo');
    }
    public function testInvalidPageCannotMakeNetworkRequest(): void
    {
        $this->expectException(GitHubException::class);
        (new ListIssues($this->repository))->run('owner', 'repo', 'open', '', '', 0);
    }
    public function testMetadataFiltersAndSortAreAppliedOnGitHub(): void
    {
        (new ListIssues($this->repository))->run('owner', 'repo', 'closed', '', '', 1,
            ['author' => 'viewer', 'assignee' => 'other', 'type' => 'Bug', 'sort' => 'comments-desc']);
        self::assertStringContainsString('author:"viewer"', $this->requests[1]['query']['q']);
        self::assertStringContainsString('assignee:"other"', $this->requests[1]['query']['q']);
        self::assertStringContainsString('type:"Bug"', $this->requests[1]['query']['q']);
        self::assertSame('comments', $this->requests[1]['query']['sort']);
        self::assertStringContainsString('state:closed', $this->requests[1]['query']['q']);
    }
}
