<?php

declare(strict_types=1);
namespace Tests;

use App\Git\GitRepository;
use App\Git\GitRunner;
use App\Git\GitException;
use App\Git\Push\ReadPushPreview;
use App\Git\Push\PushCommits;
use PHPUnit\Framework\TestCase;

trait PushRepositoryFixture
{
    protected string $directory;
    protected string $remote;
    protected GitRepository $repo;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/push-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->remote = $this->directory . '/remote.git';
        $runner = new GitRunner('git', 15);
        $runner->run(['init', '--bare', $this->remote]);
        mkdir($this->directory . '/local');
        $runner->run(['init', '-b', 'main'], $this->directory . '/local');
        $this->repo = new GitRepository($runner, $this->directory . '/local');
        $this->repo->runOrFail(['config', 'user.name', 'Test']);
        $this->repo->runOrFail(['config', 'user.email', 'test@example.invalid']);
        $this->repo->runOrFail(['remote', 'add', 'origin', $this->remote]);
        $this->commit('base.txt', 'base');
        $this->repo->runOrFail(['push', '-u', 'origin', 'main']);
    }
    protected function commit(string $path, string $message): void
    {
        file_put_contents($this->repo->path . '/' . $path, $message);
        $this->repo->runOrFail(['add', '--', $path]);
        $this->repo->runOrFail(['commit', '-m', $message]);
    }
    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname());
        }
        rmdir($this->directory);
    }
}

final class ReadPushPreviewTest extends TestCase
{
    use PushRepositoryFixture;

    public function testOnlyCommittedChangesArePreviewed(): void
    {
        $reader = new ReadPushPreview($this->repo);
        self::assertFalse($reader->run($this->remote, 'origin')['canPush']);
        $this->commit('a space.txt', "First message\n\nBody");
        $this->commit("new\nline.txt", 'Second message');
        file_put_contents($this->repo->path . '/uncommitted.txt', 'not sent');
        $preview = $reader->run($this->remote, 'origin', 'main', true);
        self::assertTrue($preview['canPush']);
        self::assertCount(2, $preview['commits']);
        self::assertSame('Second message', $preview['commits'][0]['message']);
        self::assertSame("First message\n\nBody", $preview['commits'][1]['message']);
        self::assertSame(['a space.txt', "new\nline.txt"], $preview['files']);
    }
    public function testNewBranchContainsFullReachableHistory(): void
    {
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'feature/test', true);
        self::assertSame('', $preview['target']);
        self::assertTrue($preview['canPush']);
        self::assertSame(['base.txt'], $preview['files']);
    }
    public function testInvalidBranchIsRejected(): void
    {
        $this->expectException(GitException::class);
        (new ReadPushPreview($this->repo))->run($this->remote, 'origin', '../bad', true);
    }
    public function testRemoteFailureIsReported(): void
    {
        $this->expectException(GitException::class);
        (new ReadPushPreview($this->repo))->run($this->directory . '/missing.git', 'origin', 'main', true);
    }
}
