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

    public function testConcurrentPreviewsKeepSeparateDestinationSnapshots(): void
    {
        if (PHP_OS_FAMILY === 'Windows') self::markTestSkipped('Uses a Unix Git wrapper to interleave fetches.');
        $otherRemote = $this->directory . '/other.git';
        $this->repo->runOrFail(['clone', '--bare', $this->remote, $otherRemote]);
        $expectedFirst = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $this->commit('other.txt', 'Other destination');
        $this->repo->runOrFail(['push', $otherRemote, 'main']);
        $expectedOther = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $ready = $this->directory . '/first-ready';
        $release = $this->directory . '/release';
        $wrapper = $this->directory . '/preview-git';
        file_put_contents($wrapper, <<<'SH'
#!/bin/sh
git "$@"
status=$?
if [ "$1" = fetch ] && [ "$status" -eq 0 ]; then
  if [ "$4" = "$GG_FIRST_REMOTE" ]; then
    touch "$GG_READY"
    count=0
    while [ ! -f "$GG_RELEASE" ] && [ "$count" -lt 150 ]; do
      sleep 0.02
      count=$((count + 1))
    done
  else
    touch "$GG_RELEASE"
  fi
fi
exit "$status"
SH);
        chmod($wrapper, 0700);
        $environment = ['GG_FIRST_REMOTE' => $this->remote, 'GG_READY' => $ready, 'GG_RELEASE' => $release];
        $output = $this->directory . '/preview.json';
        $errors = $this->directory . '/preview-error.txt';
        $script = <<<'PHP'
require $argv[1];
$repo = new App\Git\GitRepository(new App\Git\GitRunner($argv[2]), $argv[3]);
echo json_encode((new App\Git\Push\ReadPushPreview($repo))->run($argv[4], 'origin', 'main', true, json_decode($argv[5], true)));
PHP;
        $process = proc_open([PHP_BINARY, '-r', $script, dirname(__DIR__, 2) . '/vendor/autoload.php',
            $wrapper, $this->repo->path, $this->remote, json_encode($environment)],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $errors, 'w']], $pipes);
        self::assertIsResource($process);
        try {
            $deadline = microtime(true) + 3;
            while (!is_file($ready) && microtime(true) < $deadline) usleep(10000);
            self::assertFileExists($ready);
            $repo = new GitRepository(new GitRunner($wrapper), $this->repo->path);
            $other = (new ReadPushPreview($repo))->run($otherRemote, 'origin', 'main', true, $environment);
            $deadline = microtime(true) + 3;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) break;
                usleep(10000);
            } while (microtime(true) < $deadline);
            self::assertFalse($status['running'], file_get_contents($errors));
            self::assertSame(0, $status['exitcode'], file_get_contents($errors));
            self::assertSame($expectedFirst, json_decode(file_get_contents($output), true)['target']);
            self::assertSame($expectedOther, $other['target']);
            self::assertSame('', trim($this->repo->runOrFail(['for-each-ref', '--format=%(refname)', 'refs/git-gui/push/'])->stdout));
        } finally {
            touch($release);
            if (proc_get_status($process)['running']) proc_terminate($process);
            proc_close($process);
        }
    }
}
