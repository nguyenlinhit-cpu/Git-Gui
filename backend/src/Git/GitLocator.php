<?php
/**
 * Làm gì: Tìm chương trình Git chạy được và ưu tiên bản đã có trên máy.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
 */


declare(strict_types=1);

namespace App\Git;


final class GitLocator
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tìm chương trình Git chạy được và ưu tiên bản đã có trên máy.
     */
    public function __construct(private array $config)
    {
    }

    /**
     * Làm gì: Tìm bản Git phù hợp để ứng dụng sử dụng.
     * Cách làm:
     * 1. Nếu người dùng chỉ định Git thì kiểm tra đúng bản đó, không tự đổi sang bản khác khi lỗi.
     * 2. Nếu chưa chỉ định thì thử Git của máy, rồi đến Git đi kèm bộ cài.
     * 3. Với Git đi kèm, chuẩn bị đường dẫn công cụ phụ và chứng chỉ cần thiết.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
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

        // Nếu máy chưa cài Git toàn cục, thử dùng bản Git đóng gói sẵn kèm ứng dụng (nếu có).
        $bundled = $this->config['bundled_git_path'] ?? null;
        if (is_string($bundled) && $bundled !== '' && $this->works($bundled)) {
            $directory = dirname($bundled);
            $parent = dirname($directory);
            // Dò thư mục chứa các lệnh phụ trợ (git-core) của bản Git đóng gói và báo cho Git qua GIT_EXEC_PATH.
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
            // Dò thư mục mẫu khởi tạo repo (templates) để lệnh `git init` hoạt động trơn tru.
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
            // Dò file chứng chỉ bảo mật SSL (CA bundle) để kết nối HTTPS tới GitHub/remote không bị lỗi chứng chỉ.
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
     * Làm gì: Đọc số phiên bản của bản Git đang.
     * Cách làm:
     * 1. Chạy Git để hỏi phiên bản.
     * 2. Lấy phần số phiên bản từ kết quả để hiển thị.
     * Dùng đến:
     * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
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

    /**
     * Làm gì: Chuyển đổi một đường dẫn từ tệp cấu hình thành đường dẫn tuyệt đối (đầy đủ từ gốc ổ đĩa).
     * Cách làm:
     * 1. Nếu đường dẫn đã là đường dẫn đầy đủ (tuyệt đối) thì đưa ra kết quả nguyên vẹn.
     * 2. Nếu là đường dẫn ngắn (tương đối), đi ngược lên 3 cấp từ backend/src/Git về thư mục gốc dự án rồi ghép thêm đường dẫn vào phía sau.
     */
    private function resolvePath(string $path): string
    {
        if ($this->isAbsolute($path)) {
            return $path;
        }

        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . $path;
    }

    /**
     * Làm gì: Nhận biết đường dẫn đã ghi đầy đủ vị trí trên máy chưa.
     * Cách làm:
     * 1. Kiểm tra dấu bắt đầu đường dẫn trên Linux hoặc macOS.
     * 2. Kiểm tra cả ổ đĩa và đường dẫn thư mục mạng của Windows.
     */
    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR)
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            || str_starts_with($path, '\\\\');
    }

    /**
     * Làm gì: Kiểm tra một chương trình Git có chạy được không.
     * Cách làm:
     * 1. Hỏi phiên bản với thời gian chờ giới hạn.
     * 2. Chỉ chấp nhận khi chạy thành công; lỗi khởi động hoặc chờ quá lâu được xem là không dùng được.
     * Dùng đến:
     * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
     */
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
