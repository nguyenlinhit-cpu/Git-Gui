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
