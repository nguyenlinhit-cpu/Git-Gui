<?php
/**
 * Làm gì: Liệt kê các thư mục con được phép và nhận biết thư mục có chứa kho Git.
 * Dùng đến:
 * - backend/src/Machine/Directories/DirectoryException.php: giữ thông báo lỗi khi không thể truy cập thư mục được chọn.
 * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
 */


declare(strict_types=1);

namespace App\Machine\Directories;


final class DirectoryBrowser
{
    // Giới hạn tối đa 1000 thư mục con mỗi lần liệt kê để thư mục khổng lồ không làm treo trình duyệt.
    public const MAX_ENTRIES = 1000;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để liệt kê các thư mục con được phép và nhận biết thư mục có chứa kho Git.
     */
    public function __construct(private readonly PathGuard $guard)
    {
    }

    /**
     * Làm gì: Liệt kê thư mục con được phép mở.
     * Cách làm:
     * 1. Nếu chưa chọn vị trí thì liệt kê những thư mục gốc được phép.
     * 2. Nếu đã chọn thì kiểm tra vị trí và đọc các thư mục con.
     * 3. Gom tên, dấu hiệu kho Git và thư mục cha để người dùng duyệt tiếp.
     * Dùng đến:
     * - backend/src/Machine/Directories/DirectoryException.php: giữ thông báo lỗi khi không thể truy cập thư mục được chọn.
     * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
     *
     * @return array{
     * path: ?string,
     * parent: ?string,
     * isRepository: bool,
     * entries: list<array{name: string, path: string, isRepository: bool}>,
     * truncated: bool
     * }
     * @throws DirectoryException khi thư mục không hợp lệ, nằm ngoài vùng cho phép hoặc không đọc được
     */
    public function list(?string $path = null): array
    {
        // Nhánh 1: Chưa truyền đường dẫn -> trả về danh sách các thư mục gốc (điểm bắt đầu duyệt).
        if ($path === null || $path === '') {
            $entries = array_map(
                static fn (string $root): array => [
                    'name' => $root,
                    'path' => $root,
                    'isRepository' => self::looksLikeRepository($root),
                ],
                $this->guard->roots(),
            );

            return ['path' => null, 'parent' => null, 'isRepository' => false, 'entries' => $entries, 'truncated' => false];
        }

        // Nhánh 2: Có đường dẫn -> nhờ PathGuard xác thực quyền truy cập rồi quét danh sách mục bên trong.
        $dir = $this->guard->resolve($path);
        $names = @scandir($dir);
        if ($names === false) {
            throw new DirectoryException("Không đọc được thư mục: {$dir}");
        }

        $entries = [];
        $truncated = false;
        foreach ($names as $name) {
            // Bỏ qua thư mục ẩn hoặc đặc biệt (., .., .git, .cache, ...).
            if ($name === '' || $name[0] === '.') {
                continue;
            }
            // Cắt dấu gạch chéo dư ở cuối để trường hợp thư mục gốc '/' không ghép thành '//etc'.
            $child = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
            if (!is_dir($child)) {
                continue;
            }
            // Kiểm tra đích thật của symlink (lối tắt): nếu trỏ ra ngoài vùng được phép thì ẩn đi.
            $real = realpath($child);
            if ($real === false || !$this->guard->contains($real)) {
                continue;
            }
            // Dừng thu thập nếu đã đạt ngưỡng tối đa 1000 thư mục con để bảo vệ hiệu năng.
            if (count($entries) >= self::MAX_ENTRIES) {
                $truncated = true;
                break;
            }
            $entries[] = ['name' => $name, 'path' => $child, 'isRepository' => self::looksLikeRepository($child)];
        }

        // Sắp xếp theo tên, không phân biệt hoa/thường và theo thứ tự số tự nhiên (thu-muc-2 đứng trước thu-muc-10).
        usort($entries, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        // Nếu đang đứng đúng tại thư mục gốc được phép thì không cho "lên" thêm (parent = null để quay lại danh sách gốc).
        $parent = $this->guard->isRoot($dir) ? null : dirname($dir);

        return [
            'path' => $dir,
            'parent' => $parent,
            'isRepository' => self::looksLikeRepository($dir),
            'entries' => $entries,
            'truncated' => $truncated,
        ];
    }

    /**
     * Làm gì: Đoán nhanh xem một thư mục có phải là kho lưu trữ Git (kho) hay không mà không cần chạy lệnh git (giúp liệt kê hàng trăm thư mục rất nhanh).
     */
    private static function looksLikeRepository(string $dir): bool
    {
        return @file_exists(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '.git');
    }
}
