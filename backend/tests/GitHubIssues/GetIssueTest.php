<?php

declare(strict_types=1);
namespace Tests\GitHubIssues;
require_once __DIR__ . '/IssueFixture.php';
use App\GitHub\Issues\GetIssue;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class GetIssueTest extends TestCase
{
    use IssueFixture;
    public function testReadAndAuthorPermissionWithoutWriteAccess(): void
    {
        $this->metadata['permissions']['push'] = false;
        $service = new GetIssue($this->repository);
        self::assertTrue($service->run('owner', 'repo', 1)['canEdit']);
        self::assertFalse($service->run('owner', 'repo', 2)['canEdit']);
        self::assertStringNotContainsString('test-token', json_encode($service->run('owner', 'repo', 1)));
    }
    public function testSidebarOnlyBelongsToRepositoryOwnerNotAuthorOrAdmin(): void
    {
        $service = new GetIssue($this->repository);
        self::assertFalse($service->run('owner', 'repo', 1)['isOwner']);
        $this->metadata['permissions']['admin'] = true;
        self::assertFalse($service->run('owner', 'repo', 1)['isOwner']);
        $this->store->save('test-token', ['login' => 'OwNeR', 'name' => 'Owner', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-28');
        self::assertTrue($service->run('owner', 'repo', 1)['isOwner']);
        self::assertFalse($service->run('owner', 'repo', 1)['authorIsOwner']);
        $this->issues[1]['user']['login'] = 'owner';
        self::assertTrue($service->run('owner', 'repo', 1)['authorIsOwner']);
    }
    public function testCommentPermissionAndPlanningStatus(): void
    {
        $service = new GetIssue($this->repository);
        $this->issues[1]['status'] = ['name' => 'In progress'];
        self::assertSame('In progress', $service->run('owner', 'repo', 1)['planningStatus']);
        self::assertTrue($service->run('owner', 'repo', 1)['canComment']);
        $this->issues[1]['locked'] = true;$this->metadata['permissions']['push'] = false;
        self::assertFalse($service->run('owner', 'repo', 1)['canComment']);
        $this->metadata['permissions']['push'] = true;
        self::assertTrue($service->run('owner', 'repo', 1)['canComment']);
        $this->metadata['archived'] = true;
        self::assertFalse($service->run('owner', 'repo', 1)['canComment']);
    }
    public function testPullRequestsCannotBeEditedAsIssues(): void
    {
        $this->issues[1]['pull_request'] = ['url' => 'PR'];
        $this->expectException(GitHubException::class);
        (new GetIssue($this->repository))->run('owner', 'repo', 1);
    }
    public function testMissingIssueIsReported(): void
    {
        $this->expectException(GitHubException::class);$this->expectExceptionCode(404);
        (new GetIssue($this->repository))->run('owner', 'repo', 99);
    }
}
