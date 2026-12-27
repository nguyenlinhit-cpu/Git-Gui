<?php

declare(strict_types=1);
namespace Tests\GitHubIssues;
require_once __DIR__ . '/IssueFixture.php';
use App\GitHub\Issues\UpdateIssue;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class UpdateIssueTest extends TestCase
{
    use IssueFixture;
    public function testCloseReopenAndEditUsePatch(): void
    {
        $service = new UpdateIssue($this->repository);
        self::assertSame('closed', $service->run('owner', 'repo', 1, ['state' => 'closed'])['state']);
        self::assertSame('open', $service->run('owner', 'repo', 1, ['state' => 'open'])['state']);
        self::assertSame('Edited', $service->run('owner', 'repo', 1, ['title' => 'Edited'])['title']);
        self::assertSame('PATCH', $this->writes[0]['method']);
    }
    public function testCannotEditOtherAuthorWithoutPermission(): void
    {
        $this->metadata['permissions']['push'] = false;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(403);
        (new UpdateIssue($this->repository))->run('owner', 'repo', 2, ['state' => 'open']);
    }
    public function testArchivedLabelCanBeRetainedWhileAddingAnotherLabel(): void
    {
        $this->issues[1]['labels'] = [$this->labels['old']];
        $result = (new UpdateIssue($this->repository))->run('owner', 'repo', 1, ['labels' => ['old', 'bug']]);
        self::assertCount(2, $result['labels']);
    }
    public function testInvalidStateDoesNotWrite(): void
    {
        $this->expectException(GitHubException::class);
        (new UpdateIssue($this->repository))->run('owner', 'repo', 1, ['state' => 'invalid']);
    }
}
