<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class DesktopRouterTest extends TestCase
{
    public function testDesktopRouterRequiresItsSessionAndPreservesOriginChecks(): void
    {
        $script = <<<'PHP'
            putenv('GIT_GUI_DESKTOP_TOKEN=test-session');
            $_SERVER = ['REQUEST_URI' => '/api/check', 'HTTP_HOST' => '127.0.0.1:8123'];
            $_GET = [];
            $request = static function (): int {
                ob_start();
                require 'desktop/router.php';
                ob_end_clean();
                return http_response_code();
            };
            $statuses = [$request()];
            $_SERVER['HTTP_X_GIT_GUI_DESKTOP'] = 'test-session';
            $_SERVER['REQUEST_URI'] = '/desktop-ready';
            $statuses[] = $request();
            $_SERVER['REQUEST_URI'] = '/api/check';
            $statuses[] = $request();
            $_SERVER['HTTP_ORIGIN'] = 'https://example.invalid';
            $statuses[] = $request();
            echo json_encode($statuses);
            PHP;
        $command = [PHP_BINARY, '-r', $script];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        self::assertSame([403, 204, 200, 403], json_decode($output, true, flags: JSON_THROW_ON_ERROR));
    }
}
