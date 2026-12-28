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
    private function becomeOwner(): void
    {
        $this->store->save('test-token', ['login' => 'owner', 'name' => 'Owner', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-28');
    }
    public function testOwnerCanChangeOpenAndClosedPlanningStatuses(): void
    {
        $this->becomeOwner();$service = new UpdateIssue($this->repository);
        foreach (['Draft', 'Backlog', 'Todo', 'In progress', 'In review', 'Done', 'Not planned'] as $status) {
            $issue = $service->run('owner', 'repo', 1, ['status' => $status]);
            self::assertSame($status, $issue['planningStatus']);
            self::assertSame(in_array($status, ['Done', 'Not planned'], true) ? 'closed' : 'open', $issue['state']);
        }
        self::assertSame('not_planned', end($this->writes)['payload']['state_reason']);
    }
    public function testDuplicateResolvesIssueNumberToId(): void
    {
        $this->becomeOwner();
        $result = (new UpdateIssue($this->repository))->run('owner', 'repo', 1, ['status' => 'Duplicate', 'duplicateNumber' => 2]);
        self::assertSame('closed', $result['state']);self::assertSame('Duplicate', $result['planningStatus']);
        self::assertSame(1002, end($this->writes)['payload']['duplicate_issue_id']);
        self::assertArrayNotHasKey('duplicateNumber', end($this->writes)['payload']);
    }
    public function testNonOwnerCannotUseAdvancedStatusEvenWithAdminPermission(): void
    {
        $this->metadata['permissions']['admin'] = true;
        foreach ([['status' => 'Todo'], ['state' => 'closed', 'state_reason' => 'not_planned'], ['status' => 'Duplicate', 'duplicateNumber' => 2]] as $input) {
            try {(new UpdateIssue($this->repository))->run('owner', 'repo', 1, $input);self::fail('Non-owner status accepted');}
            catch (GitHubException $error) {self::assertSame(403, $error->status);}
        }
        self::assertSame([], $this->writes);
    }
    public function testInvalidOrConflictingStatusAndDuplicateTargetsDoNotWrite(): void
    {
        $this->becomeOwner();$service = new UpdateIssue($this->repository);
        foreach ([['status' => null], ['status' => []], ['status' => 'unknown'], ['status' => 'Todo', 'state' => 'closed'],
            ['status' => 'Todo', 'state_reason' => 'completed'], ['state' => 'open', 'state_reason' => 'not_planned'],
            ['status' => 'Duplicate'], ['status' => 'Duplicate', 'duplicateNumber' => 1], ['status' => 'Duplicate', 'duplicateNumber' => '2'],
            ['status' => 'Todo', 'duplicateNumber' => 2]] as $input) {
            try {$service->run('owner', 'repo', 1, $input);self::fail('Invalid input accepted');}
            catch (GitHubException $error) {self::assertSame(400, $error->status);}
        }
        $this->issues[2]['pull_request'] = [];
        try {$service->run('owner', 'repo', 1, ['status' => 'Duplicate', 'duplicateNumber' => 2]);self::fail('PR target accepted');}
        catch (GitHubException $error) {self::assertSame(400, $error->status);}
        self::assertSame([], $this->writes);
    }
    public function testLegacyCloseReasonsAndUnsupportedStatus(): void
    {
        $this->becomeOwner();$this->statusesAvailable = false;
        $service = new UpdateIssue($this->repository);
        self::assertSame('not_planned', $service->run('owner', 'repo', 1, ['state' => 'closed', 'state_reason' => 'not_planned'])['stateReason']);
        self::assertSame('duplicate', $service->run('owner', 'repo', 1, ['state' => 'closed', 'state_reason' => 'duplicate', 'duplicateNumber' => 2])['stateReason']);
        $count = count($this->writes);
        try {$service->run('owner', 'repo', 1, ['status' => 'Todo']);self::fail('Unsupported status accepted');}
        catch (GitHubException $error) {self::assertSame(404, $error->status);}
        self::assertCount($count, $this->writes);
    }
    public function testInvalidStateDoesNotWrite(): void
    {
        $this->expectException(GitHubException::class);
        (new UpdateIssue($this->repository))->run('owner', 'repo', 1, ['state' => 'invalid']);
    }
}
