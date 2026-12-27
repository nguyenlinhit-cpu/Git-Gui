<?php

declare(strict_types=1);

namespace App\Shared;

/*
 * Bộ chạy tiến trình ngoài dùng chung cho GitRunner và GhRunner.
 * Tham số được truyền dạng mảng (bypass_shell = true), hỗ trợ timeout và chuẩn hóa CRLF -> LF.
 */
final class ProcessRunner
{
    private const POLL_INTERVAL_US = 10_000;

    /**
     * @param list<string>          $args
     * @param array<string, string> $envOverrides
     * @throws ProcessException khi không chạy được hoặc quá thời gian chờ
     */
    public function run(
        string $binary,
        array $args,
        ?string $cwd = null,
        int $timeout = 30,
        array $envOverrides = [],
        string $label = 'tiến trình',
    ): ProcessResult {
        if ($cwd !== null && !is_dir($cwd)) {
            throw new ProcessException("Thư mục làm việc không tồn tại: {$cwd}");
        }

        // Windows không hỗ trợ đọc pipe không chặn nên ghi ra file tạm.
        $useTempFiles = PHP_OS_FAMILY === 'Windows';
        $outFile = $errFile = null;

        if ($useTempFiles) {
            $outFile = $this->makeTempFile();
            $errFile = $this->makeTempFile();
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['file', $outFile, 'w'],
                2 => ['file', $errFile, 'w'],
            ];
        } else {
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
        }

        $env = array_merge(getenv(), $envOverrides);
        $command = array_merge([$binary], array_values($args));
        $process = @proc_open($command, $descriptors, $pipes, $cwd, $env, ['bypass_shell' => true]);

        if (!is_resource($process)) {
            $this->cleanup($outFile, $errFile);
            throw new ProcessException("Không thể khởi chạy {$label} tại: {$binary}");
        }

        fclose($pipes[0]);

        $stdout = '';
        $stderr = '';
        if (!$useTempFiles) {
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
        }

        $deadline = microtime(true) + $timeout;
        $exitCode = -1;

        while (true) {
            if (!$useTempFiles) {
                $stdout .= (string) fread($pipes[1], 8192);
                $stderr .= (string) fread($pipes[2], 8192);
            }

            $status = proc_get_status($process);
            if (!$status['running']) {
                $exitCode = $status['exitcode'];
                break;
            }

            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                if (!$useTempFiles) {
                    fclose($pipes[1]);
                    fclose($pipes[2]);
                }
                proc_close($process);
                $this->cleanup($outFile, $errFile);
                throw new ProcessException(
                    "Lệnh {$label} vượt quá thời gian chờ ({$timeout} giây) và đã bị dừng.",
                );
            }

            usleep(self::POLL_INTERVAL_US);
        }

        if ($useTempFiles) {
            proc_close($process);
            $stdout = (string) file_get_contents($outFile);
            $stderr = (string) file_get_contents($errFile);
            $this->cleanup($outFile, $errFile);
        } else {
            stream_set_blocking($pipes[1], true);
            stream_set_blocking($pipes[2], true);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        return new ProcessResult(
            str_replace("\r\n", "\n", $stdout),
            str_replace("\r\n", "\n", $stderr),
            $exitCode,
        );
    }

    private function makeTempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'gitgui');
        if ($file === false) {
            throw new ProcessException('Không tạo được file tạm để đọc đầu ra tiến trình.');
        }

        return $file;
    }

    private function cleanup(?string ...$files): void
    {
        foreach ($files as $file) {
            if ($file !== null && is_file($file)) {
                @unlink($file);
            }
        }
    }
}
