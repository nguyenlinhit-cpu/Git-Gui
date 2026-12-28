<?php

declare(strict_types=1);

namespace Tests;

use App\Git\GitException;
use App\Git\GitLocator;
use PHPUnit\Framework\TestCase;

final class GitLocatorTest extends TestCase
{
    public function testPrefersSystemGitAndFallsBackWhenPathHasNoGit(): void
    {
        $path = getenv('PATH');
        $exec = getenv('GIT_EXEC_PATH');
        $templates = getenv('GIT_TEMPLATE_DIR');
        $binary = trim((string) shell_exec(DIRECTORY_SEPARATOR === '\\' ? 'where git' : 'command -v git'));
        if (DIRECTORY_SEPARATOR === '\\') {
            $binary = strtok($binary, "\r\n") ?: '';
        }
        $locator = new GitLocator(['bundled_git_path' => $binary]);
        try {
            self::assertSame('git', $locator->locate());
            putenv('PATH=/nonexistent');
            self::assertSame($binary, $locator->locate());
        } finally {
            foreach (['PATH' => $path, 'GIT_EXEC_PATH' => $exec, 'GIT_TEMPLATE_DIR' => $templates] as $key => $value) {
                putenv($value === false ? $key : $key . '=' . $value);
            }
        }
    }
    public function testLocatesGitInPathAndReturnsVersion(): void
    {
        $locator = new GitLocator(['git_path' => null, 'git_timeout' => 30]);

        $this->assertNotSame('', $locator->locate());
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $locator->version());
    }

    public function testThrowsWhenConfiguredPathDoesNotExist(): void
    {
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'khong-ton-tai-' . bin2hex(random_bytes(4))
            . DIRECTORY_SEPARATOR . 'git';

        $this->expectException(GitException::class);
        (new GitLocator(['git_path' => $missing]))->locate();
    }
}
