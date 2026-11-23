<?php

declare(strict_types=1);

namespace App\Git;

// Tìm git theo thứ tự: (1) git_path trong config, (2) `git` trong PATH.
final class GitLocator
{
    public function __construct(private array $config)
    {
    }

    /**
     * @return string Đường dẫn (hoặc tên lệnh) git dùng được
     * @throws GitException nếu không tìm thấy git
     */
    public function locate(): string
    {
        $configured = $this->config['git_path'] ?? null;

        if (is_string($configured) && $configured !== '') {
            $path = $this->resolvePath($configured);
            if ($this->works($path)) {
                return $path;
            }
            // Đã chỉ định rõ thì không lặng lẽ chuyển sang PATH.
            throw new GitException(
                "Không chạy được git tại đường dẫn đã cấu hình: {$path}\n"
                . "Hãy sửa 'git_path' trong config/app.php, hoặc đặt thành null để tìm trong PATH.",
            );
        }

        // Thử chạy trực tiếp `git`, hệ điều hành sẽ tự tìm trong PATH.
        if ($this->works('git')) {
            return 'git';
        }

        throw new GitException(
            "Không tìm thấy git trên máy này.\n"
            . "- Windows: cài Git for Windows tại https://git-scm.com/download/win\n"
            . "- NixOS/Nix: chạy `nix develop` hoặc thêm pkgs.git vào môi trường\n"
            . "- Linux/macOS: cài bằng trình quản lý gói (apt, dnf, brew, ...)\n"
            . "Sau khi cài, mở lại terminal. Hoặc đặt 'git_path' trong config/app.php.",
        );
    }

    /**
     * @return string Phiên bản, ví dụ "2.43.0"
     * @throws GitException
     */
    public function version(): string
    {
        $runner = new GitRunner($this->locate(), (int) ($this->config['git_timeout'] ?? 30));
        $result = $runner->run(['--version']);

        if (!$result->isSuccess()) {
            throw new GitException(
                'Không đọc được phiên bản git.',
                $result->exitCode,
                $result->stderr,
            );
        }

        // Đầu ra dạng "git version 2.43.0" hoặc "git version 2.43.0.windows.1".
        if (preg_match('/(\d+\.\d+\.\d+)/', $result->stdout, $m) === 1) {
            return $m[1];
        }

        return trim(str_replace('git version', '', $result->stdout));
    }

    // Đường dẫn tương đối được tính từ thư mục gốc dự án.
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

    // Thử chạy `<git> --version` để biết có dùng được không.
    private function works(string $gitPath): bool
    {
        try {
            $result = (new GitRunner($gitPath, 10))->run(['--version']);
        } catch (GitException) {
            return false;
        }

        return $result->isSuccess() && str_contains($result->stdout, 'git version');
    }
}
