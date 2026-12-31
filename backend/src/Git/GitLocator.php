<?php

declare(strict_types=1);

namespace App\Git;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Đóng vai trò "người đi tìm chương trình Git" trên máy tính của người dùng.
 *   Vì ứng dụng Git GUI không tự xử lý file .git từ đầu mà điều khiển phần mềm
 *   Git thật đã cài trên máy, nên trước tiên phải biết file chạy `git` (hoặc `git.exe`)
 *   nằm ở đâu và kiểm tra xem nó có hoạt động bình thường không.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Thường được gọi khi khởi động backend hoặc khi kiểm tra môi trường/trạng thái
 *     hệ thống (từ Router, bootstrap ứng dụng hoặc endpoint kiểm tra sức khỏe /api/health).
 *   - Đọc cấu hình từ mảng $config (thường nạp từ file `config/app.php`).
 *   - Gọi tới: `GitRunner` (để chạy thử `git --version`), `GitException` (để báo lỗi
 *     khi không tìm thấy Git), và các hàm hệ thống PHP (`putenv`, `is_dir`, `is_file`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Kiểm tra nếu file cấu hình `config/app.php` có ghi sẵn đường dẫn `'git_path'`
 *      thì kiểm tra đúng đường dẫn đó (nếu sai thì báo lỗi ngay, không tự ý đổi).
 *   2. Nếu không cấu hình riêng, thử gọi thẳng lệnh `git` để hệ điều hành tự tìm trong PATH.
 *   3. Nếu trong PATH cũng không có, kiểm tra tiếp bản Git đóng gói sẵn (`bundled_git_path`,
 *      thường đi kèm bản cài đặt desktop Windows) và tự động thiết lập các biến môi trường
 *      phụ trợ (GIT_EXEC_PATH, GIT_TEMPLATE_DIR, GIT_SSL_CAINFO).
 *   4. Nếu cả 3 cách đều thất bại, ném GitException kèm hướng dẫn cài Git cho từng hệ điều hành.
 * =============================================================================
 */
final class GitLocator
{
    /**
     * Chức năng:
     *   Khởi tạo "người tìm Git" và ghi nhớ bộ cấu hình ứng dụng để dùng cho các hàm tìm kiếm.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $config (array) - Mảng cấu hình ứng dụng (chứa các khóa như 'git_path',
     *     'bundled_git_path', 'git_timeout').
     *   - Đầu ra: Đối tượng GitLocator đã sẵn sàng sử dụng.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu trực tiếp $config vào thuộc tính private.
     *
     * Cách hoạt động:
     *   - Bước 1: Nhận mảng cấu hình và lưu vào thuộc tính `$this->config`.
     */
    public function __construct(private array $config)
    {
    }

    /**
     * Chức năng:
     *   Tìm ra đường dẫn (hoặc tên lệnh) của chương trình Git đang hoạt động được trên máy.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số (sử dụng `$this->config` đã lưu).
     *   - Đầu ra: (string) Đường dẫn đầy đủ tới file thực thi Git hoặc chuỗi `'git'` dùng được.
     *   - Ngoại lệ: Ném `GitException` nếu không tìm thấy bản Git nào hoạt động.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->resolvePath()`, `$this->works()` (bên trong gọi `GitRunner::run(['--version'])`).
     *   - Gọi `putenv()` của PHP để thiết lập biến môi trường cho Git đóng gói sẵn (portable).
     *   - Ném `GitException` khi cấu hình sai hoặc máy chưa cài Git.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `'git_path'` trong cấu hình. Nếu có, chuẩn hóa đường dẫn qua `resolvePath()`
     *     và chạy thử qua `works()`. Chạy được thì trả về ngay; thất bại thì báo lỗi luôn
     *     (không âm thầm chuyển sang chỗ khác vì người dùng đã chỉ định rõ).
     *   - Bước 2: Thử chạy trực tiếp lệnh `'git'` để hệ điều hành tự tìm trong biến môi trường PATH.
     *   - Bước 3: Nếu vẫn chưa có, kiểm tra `'bundled_git_path'` (Git đi kèm bộ cài ứng dụng).
     *     Nếu chạy được, dò tìm các thư mục phụ trợ (`git-core`, `templates`, chứng chỉ SSL `ca-bundle.crt`)
     *     cạnh file Git đó rồi gán vào biến môi trường tương ứng để Git chạy không bị lỗi thiếu file.
     *   - Bước 4: Nếu tất cả đều không tìm thấy, ném `GitException` kèm hướng dẫn cài đặt chi tiết.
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
     * Chức năng:
     *   Hỏi và trích xuất số phiên bản của chương trình Git trên máy (ví dụ: "2.43.0")
     *   để hiển thị thông tin môi trường cho người dùng.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (string) Chuỗi số phiên bản Git, ví dụ `"2.43.0"`.
     *   - Ngoại lệ: Ném `GitException` nếu không tìm thấy Git hoặc lệnh lấy phiên bản bị lỗi.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->locate()` để tìm đường dẫn Git.
     *   - Tạo `new GitRunner(...)` và gọi `GitRunner::run(['--version'])` (chạy `git --version`).
     *   - Ném `GitException` nếu lệnh không thành công.
     *
     * Cách hoạt động:
     *   - Bước 1: Tìm đường dẫn Git hợp lệ và khởi tạo `GitRunner` với thời gian chờ từ cấu hình (mặc định 30 giây).
     *   - Bước 2: Chạy lệnh `git --version`. Nếu lệnh thất bại, ném `GitException` kèm mã lỗi và stderr.
     *   - Bước 3: Dùng biểu thức chính quy (regex) bắt chuỗi 3 cụm số dạng `X.Y.Z` (ví dụ `2.43.0`).
     *   - Bước 4: Nếu không khớp mẫu `X.Y.Z`, loại bỏ chữ `"git version"` rồi cắt khoảng trắng thừa để trả về.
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
     * Chức năng:
     *   Chuyển đổi một đường dẫn từ file cấu hình thành đường dẫn tuyệt đối (đầy đủ từ gốc ổ đĩa).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $path (string) - Đường dẫn cấu hình (có thể đã đầy đủ hoặc tương đối như "tools/git").
     *   - Đầu ra: (string) Đường dẫn đầy đủ có thể dùng trực tiếp để khởi chạy.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->isAbsolute($path)` để kiểm tra dạng đường dẫn.
     *   - Gọi `dirname(__DIR__, 3)` của PHP để lấy thư mục gốc của toàn dự án.
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu `$path` đã là đường dẫn đầy đủ (tuyệt đối) thì trả về nguyên vẹn.
     *   - Bước 2: Nếu là đường dẫn ngắn (tương đối), đi ngược lên 3 cấp từ `backend/src/Git`
     *     về thư mục gốc dự án rồi ghép thêm `$path` vào phía sau.
     */
    private function resolvePath(string $path): string
    {
        if ($this->isAbsolute($path)) {
            return $path;
        }

        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . $path;
    }

    /**
     * Chức năng:
     *   Kiểm tra xem một chuỗi đường dẫn có phải là đường dẫn tuyệt đối (đầy đủ) hay không,
     *   hỗ trợ cả hệ điều hành Linux/macOS lẫn Windows.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $path (string) - Đường dẫn cần kiểm tra.
     *   - Đầu ra: (bool) `true` nếu là đường dẫn đầy đủ, `false` nếu là đường dẫn tương đối.
     *
     * Gọi đến đâu:
     *   - Dùng các hàm chuỗi chuẩn của PHP: `str_starts_with()`, `preg_match()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra xem đường dẫn có bắt đầu bằng dấu phân cách thư mục hệ thống hoặc `'/'` (Linux/macOS).
     *   - Bước 2: Kiểm tra mẫu ổ đĩa Windows dạng `C:\` hoặc `C:/` bằng regex `/^[A-Za-z]:[\\\\\/]/`.
     *   - Bước 3: Kiểm tra đường dẫn thư mục mạng Windows dạng `\\server\share`. Đúng một trong các điều kiện thì trả `true`.
     */
    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR)
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            || str_starts_with($path, '\\\\');
    }

    /**
     * Chức năng:
     *   Kiểm tra thử xem chương trình Git tại một đường dẫn cụ thể có thực sự chạy được hay không.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $gitPath (string) - Đường dẫn hoặc tên lệnh cần thử nghiệm (ví dụ `'git'` hoặc `'C:\Git\git.exe'`).
     *   - Đầu ra: (bool) `true` nếu chạy thành công và đúng là Git thật; `false` trong mọi trường hợp lỗi.
     *
     * Gọi đến đâu:
     *   - Tạo `new GitRunner($gitPath, 10)` và gọi `GitRunner::run(['--version'])` (chạy `git --version`).
     *   - Gọi `GitResult::isSuccess()` và bắt ngoại lệ `GitException`.
     *
     * Cách hoạt động:
     *   - Bước 1: Tạo `GitRunner` tạm với giới hạn thời gian 10 giây để chạy thử `git --version`.
     *   - Bước 2: Nếu gặp `GitException` (không khởi chạy được hoặc bị treo quá 10 giây) thì bắt lại và trả về `false`.
     *   - Bước 3: Xác nhận lệnh trả về mã thành công (0) VÀ đầu ra có chứa cụm chữ `'git version'`.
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
