<?php

declare(strict_types=1);
namespace Tests\GitHubIssues\Discussion;
require_once __DIR__ . '/../IssueFixture.php';

use App\GitHub\GitHubException;
use App\GitHub\Issues\Discussion\CreateIssueComment;
use PHPUnit\Framework\TestCase;
use Tests\GitHubIssues\IssueFixture;

final class CreateIssueCommentTest extends TestCase
{
    use IssueFixture;

    public function testReaderCanCommentOnOpenAndClosedIssues(): void
    {
        $this->metadata['permissions']['push'] = false;
        $service = new CreateIssueComment($this->repository);
        foreach ([1, 2] as $number) {
            self::assertGreaterThan(0, $service->run('owner', 'repo', $number, '**Xin chào**')['id']);
            self::assertSame('**Xin chào**', end($this->writes)['payload']['body']);
        }
    }
    public function testEmptyInvalidOrOversizedBodyDoesNotWrite(): void
    {
        foreach (['', "  \n ", "bad\0body", "\xff", str_repeat('a', 65537)] as $body) {
            try {(new CreateIssueComment($this->repository))->run('owner', 'repo', 1, $body);self::fail('Invalid body accepted');}
            catch (GitHubException $error) {self::assertSame(400, $error->status);}
        }
        self::assertSame([], $this->writes);
    }
    public function testArchivedAndLockedIssuesRejectReaders(): void
    {
        $service = new CreateIssueComment($this->repository);
        $this->metadata['permissions']['push'] = false;$this->issues[1]['locked'] = true;
        try {$service->run('owner', 'repo', 1, 'Comment');self::fail('Locked issue accepted');}
        catch (GitHubException $error) {self::assertSame(403, $error->status);}
        self::assertSame([], $this->writes);
        $this->metadata['permissions']['push'] = true;
        self::assertGreaterThan(0, $service->run('owner', 'repo', 1, 'Collaborator comment')['id']);
        $count = count($this->writes);$this->metadata['archived'] = true;
        try {$service->run('owner', 'repo', 1, 'Comment');self::fail('Archived issue accepted');}
        catch (GitHubException $error) {self::assertSame(403, $error->status);}
        self::assertCount($count, $this->writes);
    }
    public function testMissingIssueAndPullRequestDoNotWrite(): void
    {
        $service = new CreateIssueComment($this->repository);
        try {$service->run('owner', 'repo', 99, 'Comment');self::fail('Missing issue accepted');}
        catch (GitHubException $error) {self::assertSame(404, $error->status);}
        $this->issues[1]['pull_request'] = [];
        try {$service->run('owner', 'repo', 1, 'Comment');self::fail('Pull request accepted');}
        catch (GitHubException $error) {self::assertSame(400, $error->status);}
        self::assertSame([], $this->writes);
    }
    public function testGitHubFailureIsReported(): void
    {
        $this->failure = 422;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(422);
        (new CreateIssueComment($this->repository))->run('owner', 'repo', 1, 'Comment');
    }
}
