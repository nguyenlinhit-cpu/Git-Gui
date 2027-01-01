<?php
/**
 * Làm gì: Giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
 * Dùng đến:
 * - backend/src/Machine/Directories/DirectoryException.php: giữ thông báo lỗi khi không thể truy cập thư mục được chọn.
 */


declare(strict_types=1);

namespace App\Machine\Directories;


final class PathGuard
{
    /** Danh sách thư mục gốc được phép (đều đã đổi về đường dẫn thật). @var list<string> */
    private array $roots = [];

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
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
     * Làm gì: Chuẩn bị giới hạn thư mục từ cấu hình ứng dụng.
     * Cách làm:
     * 1. Đọc danh sách thư mục được phép trong cấu hình.
     * 2. Dùng danh sách đó để kiểm tra các đường dẫn về sau.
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
     * Làm gì: Lấy danh sách các thư mục gốc được phép (đã đổi về đường dẫn thật).
     *
     * @return list<string>
     */
    public function roots(): array
    {
        return $this->roots;
    }

    /**
     * Làm gì: Tìm đúng vị trí thư mục trên máy và kiểm tra có được dùng không.
     * Cách làm:
     * 1. Kiểm tra đường dẫn được cung cấp và tìm vị trí thực tế.
     * 2. Từ chối nếu không phải thư mục hoặc nằm ngoài vùng được phép.
     * 3. Giữ đường dẫn hợp lệ để phần đọc hoặc ghi tệp sử dụng.
     * Dùng đến:
     * - backend/src/Machine/Directories/DirectoryException.php: giữ thông báo lỗi khi không thể truy cập thư mục được chọn.
     *
     * @throws DirectoryException
     */
    public function resolve(string $requested): string
    {
        // Chặn chuỗi rỗng hoặc có ký tự NUL trước khi gọi realpath() để giải bỏ ".." và symlink.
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

    /**
     * Làm gì: Kiểm tra đường dẫn thực tế có nằm trong vùng được phép không.
     * Cách làm:
     * 1. Thống nhất cách viết đường dẫn cần kiểm tra.
     * 2. So với từng thư mục gốc được phép, chấp nhận khi ở đúng gốc hoặc bên trong gốc.
     */
    public function contains(string $path): bool
    {
        foreach ($this->roots as $root) {
            if (self::isWithin($path, $root)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Làm gì: Nhận biết đường dẫn đang ở một thư mục gốc được phép.
     * Cách làm:
     * 1. Thống nhất cách viết đường dẫn đang xem.
     * 2. So khớp với các thư mục gốc để biết khi nào không được đi lên nữa.
     */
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

    /**
     * Làm gì: Thống nhất cách viết một đường dẫn về dạng đồng nhất để so sánh chính xác trên mọi hệ điều hành.
     */
    private static function normalize(string $path): string
    {
        return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }

    /**
     * Làm gì: Kiểm tra đường dẫn ở đúng thư mục gốc hoặc nằm trong thư mục đó.
     * Cách làm:
     * 1. So sánh hai vị trí sau khi thống nhất cách viết.
     * 2. Chỉ nhận phần bên trong có đúng dấu ngăn thư mục, tránh nhầm tên gần giống.
     */
    private static function isWithin(string $path, string $root): bool
    {
        // Trường hợp gốc là '/' (cho phép mở toàn máy trên Linux/macOS): mọi đường dẫn tuyệt đối đều nằm trong.
        if ($root === DIRECTORY_SEPARATOR || $root === '/') {
            return str_starts_with($path, DIRECTORY_SEPARATOR);
        }

        $path = self::normalize($path);
        $root = self::normalize($root);
        if ($path === '' || $root === '') {
            return false;
        }

        // Windows không phân biệt chữ hoa/thường trong tên ổ đĩa và thư mục (C:\Users == c:\users).
        if (PHP_OS_FAMILY === 'Windows') {
            if (strcasecmp($path, $root) === 0) {
                return true;
            }

            return strncasecmp($path, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) === 0;
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
