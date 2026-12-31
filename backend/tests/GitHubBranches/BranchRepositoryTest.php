<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;
require_once __DIR__ . '/BranchFixture.php';
use App\GitHub\Branches\BranchRepository;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BranchRepositoryTest extends TestCase
{
    use BranchFixture;
    public function testSessionIsRequiredBeforeAnyRequest(): void
    {
        $this->store->clear();
        $this->expectException(GitHubException::class);
        $this->expectExceptionCode(401);
        $this->repository()->open('owner', 'repo', true);
    }
    public function testReadOnlyAndArchivedRepositoriesCannotWrite(): void
    {
        foreach ([['push' => false, 'admin' => false], ['push' => true, 'admin' => false]] as $permissions) {
            $this->metadata['permissions'] = $permissions;
            $this->metadata['archived'] = $permissions['push'];
            try {
                $this->repository()->open('owner', 'repo', true);
                self::fail('Write access must be denied');
            } catch (GitHubException $error) { self::assertSame(403, $error->status); }
        }
        self::assertSame([], $this->writes);
    }
    public function testCliTokenRemainsInternal(): void
    {
        $this->store->save('gh-cli', ['login' => 'owner', 'name' => 'Test', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-28');
        $binary = $this->directory . '/fake-gh';
        file_put_contents($binary, "#!/bin/sh\n[ \"\$1 \$2\" = 'auth token' ] || exit 1\nprintf cli-test-token\n");
        chmod($binary, 0700);
        $this->expectedToken = 'cli-test-token';
        self::assertTrue($this->repository(new GitHubCliClient($binary, $this->directory))->open('owner', 'repo', true)['canWrite']);
    }
    public static function badNames(): array
    {
        return array_map(static fn ($name) => [$name], ['', '../bad', 'bad name', '-bad', 'bad..name', 'a//b', 'a.lock', 'a/.b', 'a@{b', 'a:b', "bad\0name", "bad\\name", 'bad[', 'bad?']);
    }
    #[DataProvider('badNames')]
    public function testInvalidBranchNamesAreRejected(string $name): void
    {
        $this->expectException(GitHubException::class);
        BranchRepository::validateName($name);
    }
    public function testUnicodeAndSlashAreAccepted(): void
    {
        self::assertSame('UX/UI-(-trí)', BranchRepository::validateName('UX/UI-(-trí)'));
    }
    public function testInvalidRepoDoesNotMakeNetworkRequest(): void
    {
        try { $this->repository()->open('../owner', 'repo'); self::fail('Invalid owner'); }
        catch (GitHubException $error) { self::assertSame(400, $error->status); }
        self::assertSame([], $this->requests);
    }
}
