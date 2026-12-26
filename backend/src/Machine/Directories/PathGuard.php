<?php

declare(strict_types=1);

namespace App\Machine\Directories;

/*
 * "NGƯỜI GÁC CỔNG" THƯ MỤC.
 *
 * Ứng dụng chỉ được làm việc bên trong một số thư mục cho phép (gọi là "thư mục gốc", cấu hình
 * ở allowed_roots trong config/app.php). Mọi đường dẫn người dùng gửi lên đều phải qua đây kiểm tra,
 * để không ai đọc/sửa được file ở chỗ khác trên máy (vd. file hệ thống).
 *
 * Điểm quan trọng: luôn đổi đường dẫn về dạng "thật" trước khi so sánh, để chặn các mẹo như
 * "/home/ban/../../etc" (đi lùi ra ngoài) hoặc lối tắt (symlink) trỏ ra ngoài.
 */
final class PathGuard
{
    /** Danh sách thư mục gốc được phép (đã đổi về đường dẫn thật). @var list<string> */
    private array $roots = [];

    /**
     * Ghi nhận danh sách thư mục được phép: đổi từng cái về đường dẫn thật,
     * bỏ cái không tồn tại, không phải thư mục, hoặc bị trùng.
     *
     * @param array<mixed> $configuredRoots Đường dẫn trong cấu hình; thư mục không tồn tại bị bỏ qua.
     */
    public function __construct(array $configuredRoots)
    {
        foreach ($configuredRoots as $item) {
            if (!is_string($item)) {
                continue;
            }
            $real = realpath($item);
            if ($real !== false && is_dir($real) && !in_array($real, $this->roots, true)) {
                $this->roots[] = $real;
            }
        }
    }

    /**
     * Đọc `allowed_roots` từ config/app.php; rỗng hoặc sai kiểu thì chỉ cho phép $defaultRoot.
     */
    public static function fromConfig(array $config, string $defaultRoot): self
    {
        $configured = $config['allowed_roots'] ?? [];
        if (!is_array($configured) || $configured === []) {
            $configured = [$defaultRoot];
        }

        return new self($configured);
    }

    /**
     * Trả về danh sách thư mục gốc được phép (để hiển thị cho người dùng).
     *
     * @return list<string>
     */
    public function roots(): array
    {
        return $this->roots;
    }

    /**
     * Kiểm tra một thư mục người dùng yêu cầu. Hợp lệ thì trả về đường dẫn thật của nó.
     *
     * Các bước:
     *   1. Đổi về đường dẫn thật (realpath: bỏ "..", giải lối tắt). Rỗng/chứa ký tự NUL/không tồn tại -> lỗi.
     *   2. Phải là thư mục (không phải file).
     *   3. Phải nằm bên trong một thư mục được phép, không thì báo lỗi kèm cách thêm thư mục.
     *
     * @throws DirectoryException
     */
    public function resolve(string $requested): string
    {
        $real = $requested === '' || str_contains($requested, "\0") ? false : realpath($requested);
        if ($real === false || !is_dir($real)) {
            throw new DirectoryException("Thư mục không tồn tại: {$requested}");
        }

        if (!$this->contains($real)) {
            throw new DirectoryException(
                'Thư mục nằm ngoài danh sách cho phép. Hãy thêm vào biến môi trường GIT_GUI_ALLOWED_ROOTS hoặc allowed_roots trong config/app.php.',
            );
        }

        return $real;
    }

    // Đường dẫn này có nằm trong (hoặc chính là) một thư mục được phép không?
    // Lưu ý: $path phải là đường dẫn thật (đã qua realpath), nếu không kết quả có thể sai.
    public function contains(string $path): bool
    {
        foreach ($this->roots as $root) {
            if (self::isWithin($path, $root)) {
                return true;
            }
        }

        return false;
    }

    // Đường dẫn này có phải CHÍNH LÀ một thư mục gốc được phép không? (dùng để biết khi nào không "lên" được nữa)
    // Bỏ qua khác biệt dấu "/" ở cuối; trên Windows không phân biệt chữ hoa/thường.
    public function isRoot(string $path): bool
    {
        if (in_array($path, $this->roots, true)) {
            return true;
        }
        foreach ($this->roots as $root) {
            if (self::normalize($path) === self::normalize($root)
                || (PHP_OS_FAMILY === 'Windows' && strcasecmp(self::normalize($path), self::normalize($root)) === 0)) {
                return true;
            }
        }

        return false;
    }

    // Chuẩn hoá đường dẫn để so sánh: đổi "/" thành dấu phân cách của hệ điều hành, bỏ dấu phân cách ở cuối.
    private static function normalize(string $path): string
    {
        return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }

    // $path có nằm trong $root không? Đúng khi $path bằng $root, hoặc bắt đầu bằng "$root/".
    // Phải có dấu "/" ở giữa, nếu không "/home/an" sẽ bị tính nhầm là nằm trong "/home/a".
    private static function isWithin(string $path, string $root): bool
    {
        // Gốc là '/' (toàn bộ máy): mọi đường dẫn tuyệt đối đều nằm trong.
        if ($root === DIRECTORY_SEPARATOR || $root === '/') {
            return str_starts_with($path, DIRECTORY_SEPARATOR);
        }

        $path = self::normalize($path);
        $root = self::normalize($root);
        if ($path === '' || $root === '') {
            return false;
        }

        // Windows không phân biệt chữ hoa/thường trong tên thư mục (C:\Users = c:\users).
        if (PHP_OS_FAMILY === 'Windows') {
            if (strcasecmp($path, $root) === 0) {
                return true;
            }

            return strncasecmp($path, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) === 0;
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
