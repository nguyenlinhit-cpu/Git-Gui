<?php

declare(strict_types=1);

namespace App\Git;

// Chạy lệnh git bằng proc_open, tham số truyền dạng mảng (không qua shell).
final class GitRunner
{
    // Chu kỳ thăm dò tiến trình (micro giây).
    private const POLL_INTERVAL_US = 10_000;

    public function __construct(
        private string $gitPath,
        private int $defaultTimeout = 30,
    ) {
    }

    /**
     * @param list<string> $args Tham số git, ví dụ ['status', '--porcelain']
     * @throws GitException khi không chạy được hoặc quá thời gian chờ
     */
    public function run(array $args, ?string $cwd = null, ?int $timeout = null): GitResult
    {
        $timeout ??= $this->defaultTimeout;

        if ($cwd !== null && !is_dir($cwd)) {
            throw new GitException("Thư mục làm việc không tồn tại: {$cwd}");
        }

        // Windows không hỗ trợ đọc pipe không chặn, nên ghi ra file tạm.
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

        // Môi trường: giữ biến hiện có (Windows cần SystemRoot, ...), ghi đè hai biến sau.
        $env = array_merge(getenv(), [
            'LC_ALL' => 'C',
            'GIT_TERMINAL_PROMPT' => '0',
        ]);

        $command = array_merge([$this->gitPath], array_values($args));
        $process = @proc_open($command, $descriptors, $pipes, $cwd, $env, ['bypass_shell' => true]);

        if (!is_resource($process)) {
            $this->cleanup($outFile, $errFile);
            throw new GitException("Không thể khởi chạy git tại: {$this->gitPath}");
        }

        // Không gửi dữ liệu vào stdin; đóng ngay để git không chờ nhập.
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
                // exitcode chỉ đáng tin ở lần đầu thấy tiến trình đã kết thúc.
                $exitCode = $status['exitcode'];
                break;
            }

            if (microtime(true) >= $deadline) {
                // Kết thúc cứng (SIGKILL) để chắc chắn không bị treo ở proc_close.
                proc_terminate($process, 9);
                if (!$useTempFiles) {
                    fclose($pipes[1]);
                    fclose($pipes[2]);
                }
                proc_close($process);
                $this->cleanup($outFile, $errFile);
                throw new GitException(
                    "Lệnh git vượt quá thời gian chờ ({$timeout} giây) và đã bị dừng.",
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
            // Đọc nốt phần dữ liệu còn lại trong pipe.
            stream_set_blocking($pipes[1], true);
            stream_set_blocking($pipes[2], true);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        return new GitResult(
            str_replace("\r\n", "\n", $stdout),
            $stderr,
            $exitCode,
        );
    }

    public function isRepository(string $path): bool
    {
        if (!is_dir($path)) {
            return false;
        }

        $result = $this->run(['rev-parse', '--is-inside-work-tree'], $path);

        return $result->isSuccess() && trim($result->stdout) === 'true';
    }

    private function makeTempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'gitgui');
        if ($file === false) {
            throw new GitException('Không tạo được file tạm để đọc đầu ra của git.');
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
