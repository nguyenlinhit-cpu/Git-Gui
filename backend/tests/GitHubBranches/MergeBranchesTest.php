<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;
require_once __DIR__ . '/BranchFixture.php';
use App\GitHub\Branches\MergeBranches;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class MergeBranchesTest extends TestCase
{
    use BranchFixture;
    public function testSourceIsMergedIntoTargetNotTheOtherWayRound(): void
    {
        $result = (new MergeBranches($this->repository()))->run('owner', 'repo', 'feature/Trí', 'main');
        self::assertSame(['base' => 'main', 'head' => str_repeat('b', 40)], $this->writes[0]['payload']);
        self::assertTrue($result['merged']);
    }
    public function testAlreadyMergedIsSuccessfulNoOp(): void
    {
        $this->failure = 204;
        self::assertFalse((new MergeBranches($this->repository()))->run('owner', 'repo', 'feature/Trí', 'main')['merged']);
    }
    public function testConflictIsReportedWithoutForceOrRetry(): void
    {
        $this->failure = 409;
        try { (new MergeBranches($this->repository()))->run('owner', 'repo', 'feature/Trí', 'main'); self::fail('Should conflict'); }
        catch (GitHubException $error) { self::assertSame(409, $error->status); self::assertStringContainsString('xung đột', $error->getMessage()); }
        self::assertCount(1, $this->writes);
    }
    public function testSameBranchIsRejectedBeforeNetwork(): void
    {
        $this->expectException(GitHubException::class);
        (new MergeBranches($this->repository()))->run('owner', 'repo', 'main', 'main');
    }
}
