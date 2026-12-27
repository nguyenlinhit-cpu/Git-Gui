<?php

declare(strict_types=1);

namespace Tests;

use App\Shared\ProcessException;
use App\Shared\ProcessRunner;
use PHPUnit\Framework\TestCase;

final class ProcessRunnerTest extends TestCase
{
    public function testRunsProcessAndNormalizesNewlines(): void
    {
        $runner = new ProcessRunner();
        $result = $runner->run(PHP_BINARY, ['-r', 'echo "line1\r\nline2\n";'], null, 10);

        $this->assertTrue($result->isSuccess());
        $this->assertSame(0, $result->exitCode);
        $this->assertSame("line1\nline2\n", $result->stdout);
    }

    public function testThrowsWhenWorkingDirectoryDoesNotExist(): void
    {
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'khong-ton-tai-' . bin2hex(random_bytes(4));

        $this->expectException(ProcessException::class);
        (new ProcessRunner())->run(PHP_BINARY, ['-v'], $missing, 10);
    }

    public function testThrowsWhenProcessExceedsTimeout(): void
    {
        $this->expectException(ProcessException::class);
        (new ProcessRunner())->run(PHP_BINARY, ['-r', 'sleep(10);'], null, 1);
    }
}
