<?php

declare(strict_types=1);

namespace App\Git;

/*
 * "NGƯỜI ĐI TÌM GIT" TRÊN MÁY.
 *
 * Ứng dụng này không tự làm việc của git, mà nhờ chương trình git đã cài trên máy.
 * Vì vậy trước hết phải biết git nằm ở đâu. Thứ tự tìm:
 *   1. Nếu file cấu hình (config/app.php) có ghi 'git_path' -> dùng đúng chỗ đó.
 *   2. Nếu không -> thử gõ lệnh `git` như trong terminal, để hệ điều hành tự tìm.
 * Không tìm được thì báo lỗi kèm hướng dẫn cài đặt.
 */
final class GitLocator
{
    // Nhận vào bộ cấu hình (đọc từ config/app.php) và cất đi để dùng sau.
    public function __construct(private array $config)
    {
    }

    /**
     * Tìm chương trình git dùng được.
     *
     * Cách làm:
     *   - Có cấu hình 'git_path': thử chạy git ở đó. Chạy được thì dùng, không thì báo lỗi ngay
     *     (không tự đổi sang chỗ khác, vì người dùng đã chỉ định rõ ràng).
     *   - Không có: thử chạy `git`. Chạy được thì dùng, không thì báo lỗi kèm cách cài git.
     *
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

        $bundled = $this->config['bundled_git_path'] ?? null;
        if (is_string($bundled) && $bundled !== '' && $this->works($bundled)) {
            $directory = dirname($bundled);
            $parent = dirname($directory);
            foreach ([
                $directory . '/libexec/git-core',
                $parent . '/ucrt64/libexec/git-core',
                $parent . '/mingw64/libexec/git-core',
            ] as $execDir) {
                if (is_dir($execDir)) {
                    putenv('GIT_EXEC_PATH=' . str_replace('\\', '/', $execDir));
                    break;
                }
            }
            foreach ([
                $directory . '/share/git-core/templates',
                $parent . '/ucrt64/share/git-core/templates',
                $parent . '/mingw64/share/git-core/templates',
            ] as $tplDir) {
                if (is_dir($tplDir)) {
                    putenv('GIT_TEMPLATE_DIR=' . str_replace('\\', '/', $tplDir));
                    break;
                }
            }
            foreach ([
                $parent . '/ucrt64/etc/ssl/certs/ca-bundle.crt',
                $parent . '/mingw64/etc/ssl/certs/ca-bundle.crt',
            ] as $caBundle) {
                if (is_file($caBundle)) {
                    putenv('GIT_SSL_CAINFO=' . str_replace('\\', '/', $caBundle));
                    break;
                }
            }
            return $bundled;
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
     * Hỏi xem git trên máy là phiên bản mấy.
     *
     * Cách làm: chạy `git --version` (git sẽ in ra "git version 2.43.0"),
     * rồi lấy riêng phần số "2.43.0" để hiển thị.
     *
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

    // Đổi đường dẫn trong cấu hình thành đường dẫn đầy đủ.
    // Đã đầy đủ (vd. "/usr/bin/git", "C:\Git\git.exe") thì giữ nguyên;
    // còn dạng ngắn (vd. "tools/git") thì ghép thêm thư mục gốc dự án ở phía trước.
    private function resolvePath(string $path): string
    {
        if ($this->isAbsolute($path)) {
            return $path;
        }

        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . $path;
    }

    // Đường dẫn này có phải dạng đầy đủ không? Đầy đủ khi bắt đầu bằng:
    //   "/" (Linux/macOS), "C:\" hoặc "C:/" (ổ đĩa Windows), "\\" (thư mục mạng Windows).
    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR)
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            || str_starts_with($path, '\\\\');
    }

    // Kiểm tra git ở chỗ này có dùng được không: thử chạy `git --version` (chờ tối đa 10 giây).
    // Dùng được khi lệnh chạy thành công VÀ in ra chữ "git version". Mọi lỗi đều tính là "không dùng được".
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
