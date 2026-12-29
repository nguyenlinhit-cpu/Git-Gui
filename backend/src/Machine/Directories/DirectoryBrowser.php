<?php

declare(strict_types=1);

namespace App\Machine\Directories;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Machine/Directories/DirectoryBrowser.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "trình duyệt thư mục" phía máy chủ (tương tự cửa sổ File Explorer / Finder thu nhỏ)
 *   dành cho hộp thoại "Chọn thư mục…" trên giao diện web.
 *   Vì trình duyệt web chặn trang web tự biết đường dẫn thật của thư mục trên máy người dùng,
 *   máy chủ PHP cần liệt kê danh sách thư mục con để người dùng bấm mở từng cấp và chọn dự án.
 *   Mọi thao tác liệt kê đều bị giới hạn bên trong vùng an toàn do `PathGuard` quy định.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi bởi: `ApiController::browse()` (khi giao diện gọi `GET /api/browse?path=...`).
 *   - Gọi tới:
 *     + `PathGuard::roots()`, `PathGuard::resolve()`, `PathGuard::contains()`, `PathGuard::isRoot()`.
 *     + `DirectoryException` (khi không đọc được thư mục hoặc đường dẫn nằm ngoài vùng cho phép).
 *     + Các hàm hệ thống tập tin PHP: `scandir()`, `is_dir()`, `realpath()`, `usort()`, `strnatcasecmp()`, `file_exists()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Nếu không có đường dẫn đầu vào (`null` hoặc `''`), trả về danh sách các thư mục gốc được phép (`allowed_roots`).
 *   2. Nếu có đường dẫn, nhờ `PathGuard::resolve()` xác thực rồi quét nội dung bằng `scandir()`.
 *   3. Lọc bỏ tệp tin, thư mục ẩn (bắt đầu bằng dấu `.`), và lối tắt (symlink) trỏ ra ngoài vùng cho phép;
 *      giới hạn tối đa `MAX_ENTRIES` (1000) mục để giao diện không bị đơ.
 *   4. Đánh dấu thư mục nào trông giống kho Git (có `.git` bên trong), sắp xếp tự nhiên theo tên,
 *      tính thư mục cha cho nút "Lên cấp trên", rồi trả kết quả về.
 * ============================================================================
 */
final class DirectoryBrowser
{
    // Giới hạn tối đa 1000 thư mục con mỗi lần liệt kê để thư mục khổng lồ không làm treo trình duyệt.
    public const MAX_ENTRIES = 1000;

    /**
     * Chức năng: Khởi tạo trình duyệt thư mục và gắn kèm "người gác cổng" `PathGuard`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$guard` (PathGuard): Đối tượng kiểm soát danh sách thư mục gốc được phép truy cập.
     *   - Đầu ra: Đối tượng `DirectoryBrowser` sẵn sàng liệt kê thư mục.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài; lưu `$guard` vào thuộc tính chỉ đọc của lớp.
     *
     * Cách hoạt động:
     *   - Bước 1: Gán `$guard` vào `$this->guard` để dùng trong phương thức `list()`.
     */
    public function __construct(private readonly PathGuard $guard)
    {
    }

    /**
     * Chức năng: Liệt kê các thư mục con của `$path` (hoặc liệt kê các thư mục gốc nếu không truyền `$path`),
     *   kèm dấu hiệu nhận biết kho Git và đường dẫn thư mục cha để điều hướng lên/xuống.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (?string): Đường dẫn thư mục muốn mở (mặc định `null` = xem danh sách thư mục gốc).
     *   - Đầu ra: Mảng kết hợp gồm:
     *     + `path`: Đường dẫn thật của thư mục đang xem (`null` nếu đang ở màn hình chọn thư mục gốc).
     *     + `parent`: Đường dẫn thư mục cha cho nút "Lên" (`null` nếu đã chạm tới thư mục gốc được phép).
     *     + `isRepository`: Thư mục hiện tại có dấu hiệu là kho Git hay không.
     *     + `entries`: Danh sách thư mục con `[{name, path, isRepository}, ...]`.
     *     + `truncated`: `true` nếu danh sách bị cắt bớt do vượt quá 1000 mục.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->guard->roots()`, `$this->guard->resolve()`, `$this->guard->contains()`, `$this->guard->isRoot()`.
     *   - Gọi `self::looksLikeRepository()` và các hàm PHP: `scandir()`, `is_dir()`, `realpath()`, `usort()`, `dirname()`.
     *   - Ném `DirectoryException` nếu không đọc được thư mục (ví dụ thiếu quyền hệ điều hành).
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu `$path` là `null` hoặc rỗng -> lấy danh sách gốc từ `$this->guard->roots()`, gắn cờ
     *     `isRepository` cho từng mục và trả về ngay.
     *   - Bước 2: Gọi `$this->guard->resolve($path)` để chuẩn hóa và đảm bảo thư mục nằm trong vùng an toàn.
     *   - Bước 3: Đọc danh sách mục con bằng `@scandir($dir)`. Nếu thất bại (`false`) -> ném `DirectoryException`.
     *   - Bước 4: Duyệt từng mục con: bỏ qua mục ẩn (bắt đầu bằng `.`), bỏ qua file thường (chỉ giữ `is_dir`),
     *     giải đường dẫn thật (`realpath`) và bỏ qua nếu symlink trỏ ra ngoài vùng `PathGuard`.
     *     Nếu đủ `MAX_ENTRIES` mục thì đặt `$truncated = true` và dừng vòng lặp.
     *   - Bước 5: Sắp xếp danh sách tự nhiên không phân biệt hoa/thường (`strnatcasecmp`, ví dụ `v2` đứng trước `v10`).
     *   - Bước 6: Tính thư mục cha (`parent = null` nếu `$dir` đã là thư mục gốc cho phép, ngược lại dùng `dirname($dir)`),
     *     rồi đóng gói kết quả trả về.
     *
     * @return array{
     *     path: ?string,
     *     parent: ?string,
     *     isRepository: bool,
     *     entries: list<array{name: string, path: string, isRepository: bool}>,
     *     truncated: bool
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
     * Chức năng: Đoán nhanh xem một thư mục có phải là kho lưu trữ Git (repository) hay không
     *   mà không cần chạy lệnh `git` (giúp liệt kê hàng trăm thư mục rất nhanh).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$dir` (string): Đường dẫn thư mục cần kiểm tra.
     *   - Đầu ra: `bool` — `true` nếu bên trong có tồn tại thư mục hoặc tệp `.git`, ngược lại `false`.
     *
     * Gọi đến đâu:
     *   - Gọi hàm hệ thống tập tin PHP `file_exists()` và `rtrim()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghép đường dẫn `$dir` với `.git` (đã loại bỏ dấu gạch chéo thừa ở cuối).
     *   - Bước 2: Dùng `@file_exists(...)` (dùng `@` để tránh cảnh báo PHP nếu thư mục không có quyền đọc)
     *     vì `.git` có thể là thư mục thông thường hoặc tệp trỏ (với Git submodule/worktree).
     */
    private static function looksLikeRepository(string $dir): bool
    {
        return @file_exists(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '.git');
    }
}
