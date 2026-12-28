<?php

declare(strict_types=1);
namespace Tests\GitHubHistory;
require_once __DIR__ . '/HistoryFixture.php';
use App\GitHub\GitHubException;
use App\GitHub\History\GetCommitChecks;
use PHPUnit\Framework\TestCase;
final class GetCommitChecksTest extends TestCase
{
    use HistoryFixture;
    public function testCombinesStatusesAndCheckRunsWithoutHidingFailures(): void
    {
        $this->statusRows = [['context' => 'lint', 'state' => 'success'], ['context' => 'deploy', 'state' => 'pending']];
        $this->checkRows = [['name' => 'test', 'status' => 'completed', 'conclusion' => 'failure'], ['name' => 'skipped', 'status' => 'completed', 'conclusion' => 'skipped']];
        $data = (new GetCommitChecks($this->access))->run('owner', 'repo', $this->historyCommit['sha']);
        self::assertSame('failure', $data['state']);self::assertSame(2, $data['passed']);self::assertSame(4, $data['total']);self::assertSame([], $data['warnings']);
    }
    public function testPaginationAndPendingThenSuccess(): void
    {
        $this->statusRows = array_fill(0, 101, ['context' => 'ci', 'state' => 'success']);
        $this->checkRows = [['name' => 'build', 'status' => 'in_progress', 'conclusion' => null]];
        $service = new GetCommitChecks($this->access);$data = $service->run('owner', 'repo', $this->historyCommit['sha']);
        self::assertSame('pending', $data['state']);self::assertSame(102, $data['total']);self::assertSame('2', $this->historyRequests[1]['query']['page']);
        $this->checkRows[0] = ['name' => 'build', 'status' => 'completed', 'conclusion' => 'neutral'];
        self::assertSame('success', $service->run('owner', 'repo', $this->historyCommit['sha'])['state']);
    }
    public function testMissingPermissionIsUnknownRatherThanSuccessful(): void
    {
        $this->statusRows = [['context' => 'lint', 'state' => 'success']];
        $this->historyFailures['commits/' . $this->historyCommit['sha'] . '/check-runs'] = 403;
        $data = (new GetCommitChecks($this->access))->run('owner', 'repo', $this->historyCommit['sha']);
        self::assertSame('unknown', $data['state']);self::assertSame(1, $data['total']);self::assertCount(1, $data['warnings']);
    }
    public function testEmptyMalformedAndAuthenticationErrors(): void
    {
        $service = new GetCommitChecks($this->access);self::assertSame('none', $service->run('owner', 'repo', $this->historyCommit['sha'])['state']);
        $this->historyOverrides['commits/' . $this->historyCommit['sha'] . '/status'] = ['statuses' => [42]];
        self::assertSame('unknown', $service->run('owner', 'repo', $this->historyCommit['sha'])['state']);
        $this->historyFailures['commits/' . $this->historyCommit['sha'] . '/check-runs'] = 401;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(401);$service->run('owner', 'repo', $this->historyCommit['sha']);
    }
    public function testInvalidShaNeverReachesApi(): void
    {
        try {(new GetCommitChecks($this->access))->run('owner', 'repo', 'main');self::fail('Invalid SHA accepted');}
        catch (GitHubException $error) {self::assertSame(400, $error->status);}
        self::assertSame([], $this->historyRequests);
    }
}
