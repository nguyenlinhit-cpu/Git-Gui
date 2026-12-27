<?php

declare(strict_types=1);

namespace App\GitHub;

// Tìm GitHub CLI (`gh`) theo thứ tự: (1) gh_path trong config, (2) `gh` trong PATH.
final class GhLocator
{
    public function __construct(private array $config)
    {
    }

    /**
     * @return string Đường dẫn (hoặc tên lệnh) `gh` dùng được
     * @throws GhException nếu không tìm thấy `gh`
     */
    public function locate(): string
    {
        $configured = $this->config['gh_path'] ?? null;

        if (is_string($configured) && $configured !== '') {
            $path = $this->resolvePath($configured);
            if ($this->works($path)) {
                return $path;
            }
            throw new GhException(
                "Không chạy được gh tại đường dẫn đã cấu hình: {$path}\n"
                . "Hãy sửa 'gh_path' trong backend/config/app.php, hoặc đặt thành null để tìm trong PATH.",
            );
        }

        if ($this->works('gh')) {
            return 'gh';
        }

        throw new GhException(
            "Không tìm thấy GitHub CLI (gh) trên máy này.\n"
            . "- Windows: chạy `winget install GitHub.cli` hoặc tải tại https://cli.github.com/\n"
            . "- macOS/Linux: cài qua brew, apt, dnf theo hướng dẫn tại https://cli.github.com/\n"
            . "Sau khi cài, mở lại terminal rồi chạy `gh auth login`.",
        );
    }

    /**
     * @throws GhException
     */
    public function version(): string
    {
        $runner = new GhRunner($this->locate(), (int) ($this->config['gh_timeout'] ?? 30));
        $result = $runner->run(['--version']);

        if (!$result->isSuccess()) {
            throw new GhException(
                'Không đọc được phiên bản GitHub CLI.',
                $result->exitCode,
                $result->stderr,
            );
        }

        return self::extractVersion($result->stdout);
    }

    public static function extractVersion(string $stdout): string
    {
        if (preg_match('/(\d+\.\d+\.\d+)/', $stdout, $m) === 1) {
            return $m[1];
        }

        $firstLine = strtok(trim($stdout), "\n");

        return trim(str_replace('gh version', '', $firstLine === false ? '' : $firstLine));
    }

    private function resolvePath(string $path): string
    {
        if ($this->isAbsolute($path)) {
            return $path;
        }

        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . $path;
    }

    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR)
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            || str_starts_with($path, '\\\\');
    }

    private function works(string $ghPath): bool
    {
        try {
            $result = (new GhRunner($ghPath, 10))->run(['--version']);
        } catch (GhException) {
            return false;
        }

        return $result->isSuccess() && str_contains($result->stdout, 'gh version');
    }
}
