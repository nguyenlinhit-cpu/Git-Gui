<?php

declare(strict_types=1);

namespace Tests;

use App\Machine\FolderPicker\NativeFolderPicker;
use PHPUnit\Framework\TestCase;

final class NativeFolderPickerTest extends TestCase
{
    public function testZenityDisplayFailureFallsBackInsteadOfReportingCancellation(): void
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            self::markTestSkipped('Zenity is only used on Linux.');
        }

        $directory = sys_get_temp_dir() . '/git-gui-picker-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($directory, 0700));
        $zenity = $directory . '/zenity';
        $previousPath = getenv('PATH');
        $previousDisplay = getenv('DISPLAY');

        try {
            putenv('PATH=' . $directory);
            putenv('DISPLAY=:0');
            self::assertNotFalse(file_put_contents($zenity, "#!/bin/sh\nexit 1\n"));
            self::assertTrue(chmod($zenity, 0700));
            $picker = new NativeFolderPicker();
            self::assertNull($picker->pick());

            self::assertNotFalse(file_put_contents($zenity, "#!/bin/sh\necho 'Failed to open display' >&2\nexit 1\n"));
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionCode(NativeFolderPicker::UNSUPPORTED_CODE);
            $this->expectExceptionMessage('Failed to open display');
            $picker->pick();
        } finally {
            putenv($previousPath === false ? 'PATH' : 'PATH=' . $previousPath);
            putenv($previousDisplay === false ? 'DISPLAY' : 'DISPLAY=' . $previousDisplay);
            if (is_file($zenity)) {
                unlink($zenity);
            }
            rmdir($directory);
        }
    }
}
