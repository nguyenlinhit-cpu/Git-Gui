<?php

declare(strict_types=1);

namespace Tests;

use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\Git\Remote\SyncRemoteRepository;
use PHPUnit\Framework\TestCase;

final class SyncRemoteRepositoryTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeDir($dir);
        }
        $this->tempDirs = [];
    }

    public function testParsesRemoteOutput(): void
    {
        $raw = "origin\thttps://github.com/LoiHoRyan/Git-Gui.git (fetch)\n"
            . "origin\thttps://github.com/LoiHoRyan/Git-Gui.git (push)\n"
            . "upstream\thttps://github.com/nguyenlinhit-cpu/Git-Gui.git (fetch)\n"
            . "upstream\thttps://github.com/nguyenlinhit-cpu/Git-Gui.git (push)\n";

        $remotes = SyncRemoteRepository::parseRemotes($raw);
        $this->assertCount(2, $remotes);
        $this->assertSame('origin', $remotes[0]['name']);
        $this->assertSame('https://github.com/LoiHoRyan/Git-Gui.git', $remotes[0]['fetchUrl']);
        $this->assertSame('upstream', $remotes[1]['name']);
    }

    public function testPushFetchPullAgainstLocalBareRemote(): void
    {
        $runner = new GitRunner((new GitLocator(['git_path' => null]))->locate());
        $bareDir = $this->makeTempDir();
        $workDir = $this->makeTempDir();

        $this->assertTrue($runner->run(['init', '--bare'], $bareDir)->isSuccess());
        $this->assertTrue($runner->run(['init', '-b', 'main'], $workDir)->isSuccess());
        $this->assertTrue($runner->run(['config', 'user.name', 'Tester'], $workDir)->isSuccess());
        $this->assertTrue($runner->run(['config', 'user.email', 'tester@example.com'], $workDir)->isSuccess());

        file_put_contents($workDir . DIRECTORY_SEPARATOR . 'README.md', "# Test\n");
        $this->assertTrue($runner->run(['add', 'README.md'], $workDir)->isSuccess());
        $this->assertTrue($runner->run(['commit', '-m', 'Initial commit'], $workDir)->isSuccess());
        $this->assertTrue($runner->run(['remote', 'add', 'origin', $bareDir], $workDir)->isSuccess());

        $sync = new SyncRemoteRepository(new GitRepository($runner, $workDir));
        $info = $sync->info();
        $this->assertSame('main', $info['branch']);
        $this->assertCount(1, $info['remotes']);
        $this->assertSame('origin', $info['remotes'][0]['name']);

        $pushRes = $sync->sync('push', 'origin', 'main', true);
        $this->assertSame('push', $pushRes['action']);

        $fetchRes = $sync->sync('fetch', 'origin');
        $this->assertSame('fetch', $fetchRes['action']);

        $pullRes = $sync->sync('pull', 'origin', 'main');
        $this->assertSame('pull', $pullRes['action']);
    }

    public function testRejectsUnsafeActionRemoteOrBranch(): void
    {
        $runner = new GitRunner((new GitLocator(['git_path' => null]))->locate());
        $dir = $this->makeTempDir();
        $this->assertTrue($runner->run(['init'], $dir)->isSuccess());

        $sync = new SyncRemoteRepository(new GitRepository($runner, $dir));

        try {
            $sync->sync('delete', 'origin');
            $this->fail('Phải chặn action không hợp lệ.');
        } catch (GitException $ex) {
            $this->assertStringContainsString('fetch, pull hoặc push', $ex->getMessage());
        }

        $this->expectException(GitException::class);
        $sync->sync('push', 'origin', '--delete');
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gitgui_sync_' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $path = $item->getPathname();
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($path);
            } else {
                @chmod($path, 0666);
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
