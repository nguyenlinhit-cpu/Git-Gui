<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;
require_once __DIR__ . '/BranchFixture.php';
use App\GitHub\Branches\RenameBranch;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class RenameBranchTest extends TestCase
{
    use BranchFixture;
    public function testRenameEncodesOriginalNameAndPreservesNewName(): void
    {
        $result = (new RenameBranch($this->repository()))->run('owner', 'repo', 'feature/Trí', 'new/Trí');
        self::assertSame(['oldName' => 'feature/Trí', 'name' => 'new/Trí'], $result);
        self::assertSame('/branches/feature%2FTr%C3%AD/rename', $this->writes[0]['path']);
        self::assertSame(['new_name' => 'new/Trí'], $this->writes[0]['payload']);
    }
    public function testDefaultRenameRequiresAdmin(): void
    {
        $this->metadata['permissions']['admin'] = false;
        $this->expectException(GitHubException::class);
        $this->expectExceptionCode(403);
        (new RenameBranch($this->repository()))->run('owner', 'repo', 'main', 'renamed');
    }
    public function testAdminCanRenameDefault(): void
    {
        (new RenameBranch($this->repository()))->run('owner', 'repo', 'main', 'renamed');
        self::assertSame('renamed', $this->metadata['default_branch']);
    }
    public function testSameNameIsRejected(): void
    {
        $this->expectException(GitHubException::class);
        (new RenameBranch($this->repository()))->run('owner', 'repo', 'main', 'main');
    }
}
