<?php

declare(strict_types=1);
namespace Tests\GitHubHistory;
require_once __DIR__ . '/HistoryFixture.php';
use App\GitHub\GitHubException;
use App\GitHub\History\GetHistoryOptions;
use PHPUnit\Framework\TestCase;
final class GetHistoryOptionsTest extends TestCase
{
    use HistoryFixture;
    public function testReadsAllBranchesAndAuthors(): void
    {
        $this->historyAuthors = array_fill(0, 101, 'viewer');
        $data = (new GetHistoryOptions($this->access))->run('owner', 'repo');
        self::assertSame(['main', 'feature/Trí'], $data['branches']);self::assertCount(101, $data['authors']);self::assertSame([], $data['warnings']);
        self::assertSame('2', end($this->historyRequests)['query']['page']);
    }
    public function testPartialFailureReportsWarningWithoutInventingOptions(): void
    {
        $this->historyFailures['contributors'] = 403;
        $data = (new GetHistoryOptions($this->access))->run('owner', 'repo');
        self::assertSame([], $data['authors']);self::assertCount(2, $data['branches']);self::assertStringContainsString('authors', $data['warnings'][0]);
        $this->historyOverrides['branches'] = [['name' => null]];
        self::assertCount(2, (new GetHistoryOptions($this->access))->run('owner', 'repo')['warnings']);
    }
    public function testAuthenticationFailureIsNotSilenced(): void
    {
        $this->historyFailures['contributors'] = 401;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(401);
        (new GetHistoryOptions($this->access))->run('owner', 'repo');
    }
}
