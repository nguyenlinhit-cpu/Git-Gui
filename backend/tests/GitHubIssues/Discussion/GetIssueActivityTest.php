<?php

declare(strict_types=1);
namespace Tests\GitHubIssues\Discussion;
require_once __DIR__ . '/../IssueFixture.php';

use App\GitHub\GitHubException;
use App\GitHub\Issues\Discussion\GetIssueActivity;
use PHPUnit\Framework\TestCase;
use Tests\GitHubIssues\IssueFixture;

final class GetIssueActivityTest extends TestCase
{
    use IssueFixture;

    public function testTimelineIncludesCommentsAndEventsWithPagination(): void
    {
        $this->timeline = array_fill(0, 49, ['event' => 'closed', 'actor' => ['login' => 'viewer'], 'created_at' => '2026-12-28T10:00:00Z']);
        $this->timeline[] = ['event' => 'commented', 'user' => ['login' => 'other'], 'body' => '**Comment**', 'created_at' => '2026-12-28T10:01:00Z'];
        $this->timeline[] = ['event' => 'reopened', 'actor' => ['login' => 'viewer']];
        $service = new GetIssueActivity($this->repository);
        $first = $service->run('owner', 'repo', 1);
        self::assertCount(50, $first['items']);self::assertTrue($first['hasNext']);
        self::assertSame('other', $first['items'][49]['author']);self::assertSame('**Comment**', $first['items'][49]['body']);
        self::assertSame('', $first['items'][0]['body']);
        $next = $service->run('owner', 'repo', 1, 2);
        self::assertSame('reopened', $next['items'][0]['event']);self::assertFalse($next['hasNext']);
        self::assertStringNotContainsString('test-token', json_encode($first));
    }
    public function testMissingActorAndEventMetadata(): void
    {
        $this->timeline = [['event' => 'assigned', 'assignee' => ['login' => 'viewer']],
            ['event' => 'labeled', 'label' => ['name' => 'bug']], ['event' => 'renamed', 'rename' => ['to' => 'New title']],
            ['event' => 'cross-referenced', 'source' => ['issue' => ['title' => 'PR', 'html_url' => 'https://github.com/owner/repo/pull/2']]]];
        $events = (new GetIssueActivity($this->repository))->run('owner', 'repo', 1)['items'];
        self::assertSame('', $events[0]['author']);self::assertSame('viewer', $events[0]['assignee']);
        self::assertSame('bug', $events[1]['label']);self::assertSame('New title', $events[2]['title']);self::assertSame('PR', $events[3]['sourceTitle']);
    }
    public function testInvalidPageAndPullRequestAreRejected(): void
    {
        $service = new GetIssueActivity($this->repository);
        foreach ([0, -1, 10001] as $page) {
            try {$service->run('owner', 'repo', 1, $page);self::fail('Invalid page accepted');}
            catch (GitHubException $error) {self::assertSame(400, $error->status);}
        }
        $this->issues[1]['pull_request'] = [];
        $this->expectException(GitHubException::class);$service->run('owner', 'repo', 1);
    }
    public function testTimelineFailureIsReported(): void
    {
        $this->timelineFailure = 403;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(403);
        (new GetIssueActivity($this->repository))->run('owner', 'repo', 1);
    }
    public function testMalformedTimelineIsReported(): void
    {
        $this->timeline = ['message' => 'Unexpected'];
        $this->expectException(GitHubException::class);$this->expectExceptionCode(502);
        (new GetIssueActivity($this->repository))->run('owner', 'repo', 1);
    }
}
