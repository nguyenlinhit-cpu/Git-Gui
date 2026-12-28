<?php

declare(strict_types=1);

namespace Tests;

use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRunner;
use PHPUnit\Framework\TestCase;

final class GitRunnerTest extends TestCase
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

    public function testIsRepositoryAfterGitInit(): void
    {
        $runner = $this->makeRunner();
        $dir = $this->makeTempDir();

        $this->assertFalse($runner->isRepository($dir));

        $result = $runner->run(['init'], $dir);
        $this->assertTrue($result->isSuccess(), $result->stderr);
        $this->assertTrue($runner->isRepository($dir));
    }

    public function testThrowsWhenTimeoutExceeded(): void
    {
        $runner = $this->makeRunner();

        $this->expectException(GitException::class);
        // Alias chạy `sleep` qua sh (Git for Windows cũng có sh) để giả lập lệnh chậm.
        $runner->run(['-c', 'alias.slow=!sleep 10', 'slow'], null, 1);
    }

    public function testQuotedEmptyGitConfigValueIsPreserved(): void
    {
        $result = $this->makeRunner()->run(['config', '--get', 'credential.helper'], null, null, [
            'GIT_CONFIG_PARAMETERS' => "'credential.helper='",
        ]);
        self::assertTrue($result->isSuccess(), $result->stderr);
        self::assertSame("\n", $result->stdout);
    }

    public function testExitedGitDoesNotWaitForBackgroundChildToCloseOutput(): void
    {
        if (PHP_OS_FAMILY === 'Windows') self::markTestSkipped('Windows uses output files instead of pipes.');
        $start = microtime(true);
        $result = $this->makeRunner()->run(['-c', 'alias.background=!sleep 3 &', 'background'], null, 1);
        self::assertTrue($result->isSuccess(), $result->stderr);
        self::assertLessThan(1.5, microtime(true) - $start);
    }

    public function testLargeOutputIsFullyRead(): void
    {
        $result = $this->makeRunner()->run(['-c', "alias.output=!printf '%0200000d' 0", 'output']);
        self::assertTrue($result->isSuccess(), $result->stderr);
        self::assertSame(str_repeat('0', 200000), $result->stdout);
    }

    private function makeRunner(): GitRunner
    {
        return new GitRunner((new GitLocator(['git_path' => null]))->locate());
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gitgui_test_' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    // Xóa đệ quy; chmod trước vì file trong .git có thể là chỉ-đọc (Windows).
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
