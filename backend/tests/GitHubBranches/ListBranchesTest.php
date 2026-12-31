<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;
require_once __DIR__ . '/BranchFixture.php';
use App\GitHub\Branches\ListBranches;
use PHPUnit\Framework\TestCase;

final class ListBranchesTest extends TestCase
{
    use BranchFixture;
    public function testAllPagesAndPermissionsAreReturnedWithoutToken(): void
    {
        for ($i = 0; $i < 100; $i++) $this->branches['branch-' . $i] = ['name' => 'branch-' . $i, 'commit' => ['sha' => str_repeat('c', 40)], 'protected' => false];
        $result = (new ListBranches($this->repository()))->run('owner', 'repo');
        self::assertCount(102, $result['branches']);
        self::assertTrue($result['canWrite']);
        self::assertSame('main', $result['defaultBranch']);
        self::assertStringNotContainsString('test-token', json_encode($result));
        self::assertStringContainsString('page=2', $this->requests[2]['url']);
    }
    public function testEmptyRepoAndReadOnlyList(): void
    {
        $this->branches = [];
        $this->metadata['permissions'] = ['push' => false, 'admin' => false];
        $result = (new ListBranches($this->repository()))->run('owner', 'repo');
        self::assertSame([], $result['branches']);
        self::assertFalse($result['canWrite']);
    }
    public function testMalformedBranchListIsReported(): void
    {
        $client = new \App\GitHub\Api\GitHubApiClient(fn ($url): array => ['status' => 200,
            'body' => json_encode(str_contains($url, '/branches') ? ['unexpected' => true] : $this->metadata)]);
        $repository = new \App\GitHub\Branches\BranchRepository($client, $this->store);
        $this->expectException(\App\GitHub\GitHubException::class);
        (new ListBranches($repository))->run('owner', 'repo');
    }
}
