<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;
require_once __DIR__ . '/BranchFixture.php';

use App\GitHub\Branches\SetDefaultBranch;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class SetDefaultBranchTest extends TestCase
{
    use BranchFixture;

    public function testUpdatesOnlyDefaultBranchUsingPatch(): void
    {
        $result = (new SetDefaultBranch($this->repository()))->run('owner', 'repo', 'feature/Trí');
        self::assertSame(['name' => 'feature/Trí', 'previousDefault' => 'main', 'changed' => true], $result);
        self::assertSame(['path' => '', 'method' => 'PATCH', 'payload' => ['default_branch' => 'feature/Trí']], $this->writes[0]);
        self::assertSame('feature/Trí', $this->metadata['default_branch']);
        self::assertCount(2, $this->branches);
    }
    public function testAdminRequiredEvenWithWriteAccess(): void
    {
        $this->metadata['permissions']['admin'] = false;
        try { (new SetDefaultBranch($this->repository()))->run('owner', 'repo', 'feature/Trí'); self::fail('Must require admin'); }
        catch (GitHubException $error) { self::assertSame(403, $error->status); }
        self::assertSame([], $this->writes);
    }
    public function testMissingBranchCannotBecomeDefault(): void
    {
        try { (new SetDefaultBranch($this->repository()))->run('owner', 'repo', 'missing'); self::fail('Must require an existing branch'); }
        catch (GitHubException $error) { self::assertSame(404, $error->status); }
        self::assertSame([], $this->writes);
    }
    public function testCurrentDefaultDoesNotSendUnnecessaryRequest(): void
    {
        self::assertFalse((new SetDefaultBranch($this->repository()))->run('owner', 'repo', 'main')['changed']);
        self::assertSame([], $this->writes);
    }
    public function testProtectedBranchCanBecomeDefault(): void
    {
        $this->branches['feature/Trí']['protected'] = true;
        self::assertTrue((new SetDefaultBranch($this->repository()))->run('owner', 'repo', 'feature/Trí')['changed']);
    }
    public function testGitHubPolicyDenialIsReportedWithoutChangingMetadata(): void
    {
        foreach ([403, 409, 422] as $status) {
            $this->failure = $status;
            try { (new SetDefaultBranch($this->repository()))->run('owner', 'repo', 'feature/Trí'); self::fail('Policy denial must be reported'); }
            catch (GitHubException $error) {
                self::assertSame($status, $error->status);
                self::assertStringNotContainsString('gộp nhánh', $error->getMessage());
            }
        }
        self::assertSame('main', $this->metadata['default_branch']);
        self::assertCount(3, $this->writes);
    }
}
