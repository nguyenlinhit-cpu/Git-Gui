<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;
require_once __DIR__ . '/BranchFixture.php';
use App\GitHub\Branches\CreateBranch;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class CreateBranchTest extends TestCase
{
    use BranchFixture;
    public function testCreatesExactNameFromSourceSha(): void
    {
        $result = (new CreateBranch($this->repository()))->run('owner', 'repo', 'new/kiểm-thử', 'feature/Trí');
        self::assertSame(['name' => 'new/kiểm-thử'], $result);
        self::assertSame(['ref' => 'refs/heads/new/kiểm-thử', 'sha' => str_repeat('b', 40)], $this->writes[0]['payload']);
        self::assertStringContainsString('feature%2FTr%C3%AD', $this->requests[1]['url']);
    }
    public function testDuplicateBranchIsReportedWithoutDeletingAnything(): void
    {
        $this->expectException(GitHubException::class);
        $this->expectExceptionCode(422);
        (new CreateBranch($this->repository()))->run('owner', 'repo', 'main', 'feature/Trí');
    }
    public function testMissingSourceIsReported(): void
    {
        $this->expectException(GitHubException::class);
        $this->expectExceptionCode(404);
        (new CreateBranch($this->repository()))->run('owner', 'repo', 'new', 'missing');
    }
}
