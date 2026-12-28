<?php

declare(strict_types=1);
namespace Tests\GitHubHistory;
require_once __DIR__ . '/HistoryFixture.php';
use App\GitHub\GitHubException;
use App\GitHub\History\GetCommit;
use PHPUnit\Framework\TestCase;
final class GetCommitTest extends TestCase
{
    use HistoryFixture;
    public function testDetailsVerificationRenamesBinaryAndPagination(): void
    {
        $this->historyFiles = array_fill(0, 100, ['filename' => 'new.php', 'previous_filename' => 'old.php', 'status' => 'renamed', 'patch' => "@@ -1 +1 @@\n-old\n+new", 'additions' => 1, 'deletions' => 1]);
        $this->historyFiles[] = ['filename' => 'image.png', 'status' => 'added'];
        $service = new GetCommit($this->access);$data = $service->run('owner', 'repo', $this->historyCommit['sha']);
        self::assertTrue($data['commit']['verified']);self::assertSame('valid', $data['commit']['verificationReason']);self::assertSame('viewer', $data['commit']['login']);
        self::assertSame('2026-12-28T01:00:00Z', $data['commit']['date']);self::assertSame('old.php', $data['files'][0]['oldPath']);self::assertTrue($data['hasNext']);
        $next = $service->run('owner', 'repo', $this->historyCommit['sha'], 2);self::assertNull($next['files'][0]['patch']);self::assertFalse($next['hasNext']);
    }
    public function testDeletedFileAndInvalidResponse(): void
    {
        $this->historyFiles = [['filename' => 'removed.txt', 'status' => 'removed']];
        $service = new GetCommit($this->access);self::assertNull($service->run('owner', 'repo', $this->historyCommit['sha'])['files'][0]['newPath']);
        $this->historyFiles = [['filename' => 123, 'status' => 'added']];
        $this->expectException(GitHubException::class);$this->expectExceptionCode(502);$service->run('owner', 'repo', $this->historyCommit['sha']);
    }
    public function testInvalidShaAndPageAreRejectedBeforeApi(): void
    {
        foreach ([['main', 1], [str_repeat('a', 40), 0], [str_repeat('a', 40), 31]] as [$sha, $page]) {
            try {(new GetCommit($this->access))->run('owner', 'repo', $sha, $page);self::fail('Invalid input accepted');}
            catch (GitHubException $error) {self::assertSame(400, $error->status);}
        }
        self::assertSame([], $this->historyRequests);
    }
    public function testGlobalStatsAndParentsAreReturnedIndependentlyOfFilePage(): void
    {
        $this->historyCommit['parents'] = [['sha' => str_repeat('b', 40)], ['sha' => str_repeat('c', 64)]];
        $this->historyCommit['stats'] = ['additions' => 2943, 'deletions' => 73, 'total' => 3016];
        $service = new GetCommit($this->access);$data = $service->run('owner', 'repo', $this->historyCommit['sha']);
        self::assertSame([str_repeat('b', 40), str_repeat('c', 64)], $data['parents']);self::assertSame(2943, $data['stats']['additions']);self::assertSame(73, $data['stats']['deletions']);
        $this->historyCommit['parents'] = [];
        self::assertSame([], $service->run('owner', 'repo', $this->historyCommit['sha'])['parents']);
    }
    public function testUnknownMetadataIsNotInventedAndMalformedMetadataIsRejected(): void
    {
        $service = new GetCommit($this->access);$data = $service->run('owner', 'repo', $this->historyCommit['sha']);
        self::assertNull($data['parents']);self::assertNull($data['stats']);
        foreach ([['parents' => 'bad'], ['parents' => [['sha' => 'main']]], ['stats' => ['additions' => -1, 'deletions' => 0, 'total' => 0]], ['stats' => ['additions' => '1', 'deletions' => 0, 'total' => 1]]] as $invalid) {
            unset($this->historyCommit['parents'], $this->historyCommit['stats']);$this->historyCommit += $invalid;
            try {$service->run('owner', 'repo', $this->historyCommit['sha']);self::fail('Malformed metadata accepted');}
            catch (GitHubException $error) {self::assertSame(502, $error->status);}
        }
    }
    public function testApiFailureIsReported(): void
    {
        $this->historyFailures['commits/' . $this->historyCommit['sha']] = 404;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(404);
        (new GetCommit($this->access))->run('owner', 'repo', $this->historyCommit['sha']);
    }
}
