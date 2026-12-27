<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;
require_once __DIR__ . '/BranchFixture.php';
use App\GitHub\Branches\DeleteBranch;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class DeleteBranchTest extends TestCase
{
    use BranchFixture;
    public function testDeletesExactRefAndReportsFallbackDefault(): void
    {
        $result = (new DeleteBranch($this->repository()))->run('owner', 'repo', 'feature/Trí');
        self::assertSame(['name' => 'feature/Trí', 'defaultBranch' => 'main'], $result);
        self::assertSame('/git/refs/heads/feature%2FTr%C3%AD', $this->writes[0]['path']);
        self::assertSame('DELETE', $this->writes[0]['method']);
        self::assertArrayNotHasKey('feature/Trí', $this->branches);
    }
    public function testDefaultAndProtectedBranchesNeverMakeDeleteRequest(): void
    {
        $this->branches['feature/Trí']['protected'] = true;
        foreach (['main', 'feature/Trí'] as $name) {
            try { (new DeleteBranch($this->repository()))->run('owner', 'repo', $name); self::fail('Must not delete'); }
            catch (GitHubException $error) { self::assertContains($error->status, [400, 403]); }
        }
        self::assertSame([], $this->writes);
    }
    public function testPermissionDeniedDoesNotDelete(): void
    {
        $this->metadata['permissions']['push'] = $this->metadata['permissions']['admin'] = false;
        try { (new DeleteBranch($this->repository()))->run('owner', 'repo', 'feature/Trí'); self::fail('Must require write'); }
        catch (GitHubException $error) { self::assertSame(403, $error->status); }
        self::assertSame([], $this->writes);
    }
}
