<?php

declare(strict_types=1);

namespace Tests;

use App\Git\GitException;
use App\Git\GitLocator;
use PHPUnit\Framework\TestCase;

final class GitLocatorTest extends TestCase
{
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
