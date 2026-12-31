<?php

declare(strict_types=1);

namespace App\Machine\Directories;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Machine/Directories/PathGuard.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "người gác cổng bảo mật thư mục" của toàn bộ ứng dụng.
 *   Ứng dụng chỉ được phép đọc/ghi/chạy lệnh Git bên trong những thư mục gốc đã cấu hình
 *   (`allowed_roots` trong `backend/config/app.php`). Mọi đường dẫn do người dùng gửi lên
 *   đều phải đi qua `PathGuard` kiểm duyệt trước để ngăn chặn hành vi truy cập trái phép
 *   ra các tệp hệ thống nhạy cảm (như `/etc`, `C:\Windows`).
 *   Đặc biệt, mọi đường dẫn đều được chuyển sang "đường dẫn thật" (`realpath`) nhằm chặn
 *   triệt để mẹo leo thư mục (`../../etc`) hoặc lối tắt (`symlink`) trỏ ra ngoài vùng an toàn.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được tạo bởi: `backend/router.php` (qua `PathGuard::fromConfig()`).
 *   - Được gọi bởi: `ApiController` (`check`, `pickFolder`, `identity`, `analysisScan`,
 *     `githubClone`, `resolveDownloadsDirectory`, `directory`) và `DirectoryBrowser`.
 *   - Gọi tới: `DirectoryException` (khi thư mục không tồn tại hoặc vượt rào) và các hàm
 *     PHP (`realpath`, `is_dir`, `str_contains`, `strcasecmp`, `strncasecmp`, `str_starts_with`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Khi khởi tạo (`__construct` / `fromConfig`), chuẩn hóa tất cả thư mục cấu hình về đường dẫn thật,
 *      loại bỏ đường dẫn hỏng/trùng lặp và lưu vào `$this->roots`.
 *   2. Khi có yêu cầu mở đường dẫn (`resolve`), kiểm tra tồn tại -> giải `realpath` -> xác nhận
 *      nằm trong ít nhất một thư mục gốc (`contains` -> `isWithin`).
 *   3. Cung cấp thêm `roots()` để hiển thị danh sách gốc và `isRoot()` để biết khi nào không
 *      thể đi lên thư mục cha được nữa.
 * ============================================================================
 */
final class PathGuard
{
    /** Danh sách thư mục gốc được phép (đều đã đổi về đường dẫn thật). @var list<string> */
    private array $roots = [];

    /**
     * Chức năng: Khởi tạo người gác cổng với danh sách thư mục gốc được phép từ cấu hình.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$configuredRoots` (array<mixed>): Danh sách đường dẫn thô từ cấu hình.
     *   - Đầu ra: Đối tượng `PathGuard` chứa danh sách `$this->roots` đã lọc sạch và chuẩn hóa.
     *
     * Gọi đến đâu:
     *   - Gọi hàm PHP `is_string()`, `realpath()`, `is_dir()`, `in_array()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Duyệt qua từng mục trong `$configuredRoots`; bỏ qua mục không phải chuỗi.
     *   - Bước 2: Dùng `realpath()` để giải đường dẫn thật trên ổ đĩa.
     *   - Bước 3: Chỉ giữ lại nếu đường dẫn thật sự tồn tại, là thư mục (`is_dir`) và chưa xuất hiện trong `$this->roots`.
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
     * Chức năng: Tạo nhanh một đối tượng `PathGuard` trực tiếp từ mảng cấu hình của `config/app.php`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *     + `$config` (array): Mảng cấu hình tổng của ứng dụng (chứa khóa `allowed_roots`).
     *     + `$defaultRoot` (string): Thư mục mặc định dự phòng (thường là thư mục gốc dự án) nếu cấu hình rỗng/lỗi.
     *   - Đầu ra: Đối tượng `PathGuard` mới khởi tạo.
     *
     * Gọi đến đâu:
     *   - Gọi `new self($configured)` (chính `__construct()` của lớp này).
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy khóa `allowed_roots` từ `$config`.
     *   - Bước 2: Nếu không phải mảng hoặc là mảng rỗng thì thay bằng `[$defaultRoot]` để ứng dụng vẫn chạy an toàn.
     *   - Bước 3: Trả về `new self($configured)`.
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
     * Chức năng: Lấy danh sách các thư mục gốc được phép (đã đổi về đường dẫn thật).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: `list<string>` — mảng các đường dẫn thư mục gốc hợp lệ.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài; trả trực tiếp thuộc tính `$this->roots`.
     *
     * Cách hoạt động:
     *   - Bước 1: Trả về mảng `$this->roots` để `ApiController::check()` hoặc `DirectoryBrowser` hiển thị cho người dùng.
     *
     * @return list<string>
     */
    public function roots(): array
    {
        return $this->roots;
    }

    /**
     * Chức năng: Kiểm duyệt một đường dẫn thư mục người dùng gửi lên; nếu tồn tại và nằm trong
     *   vùng được phép thì trả về đường dẫn thật đã chuẩn hóa.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$requested` (string): Đường dẫn thư mục người dùng yêu cầu mở.
     *   - Đầu ra: `string` — đường dẫn thật tuyệt đối của thư mục sau khi đã qua `realpath()`.
     *
     * Gọi đến đâu:
     *   - Gọi `str_contains()`, `realpath()`, `is_dir()`, `$this->contains()`.
     *   - Ném `DirectoryException` nếu thư mục không tồn tại, là file, chứa ký tự NUL, hoặc nằm ngoài vùng cho phép.
     *
     * Cách hoạt động:
     *   - Bước 1: Chặn chuỗi rỗng và chuỗi chứa byte NUL (`"\0"`, kỹ thuật tấn công cắt chuỗi), sau đó gọi `realpath()`.
     *   - Bước 2: Nếu `realpath()` thất bại hoặc không phải thư mục -> ném `DirectoryException("Thư mục không tồn tại...")`.
     *   - Bước 3: Gọi `$this->contains($real)` để kiểm tra thư mục thật có nằm trong `allowed_roots` không.
     *     Nếu nằm ngoài -> ném `DirectoryException` kèm hướng dẫn cấu hình `GIT_GUI_ALLOWED_ROOTS`.
     *   - Bước 4: Hợp lệ hoàn toàn -> trả về `$real`.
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
     * Chức năng: Kiểm tra xem một đường dẫn thật có nằm bên trong (hoặc trùng khớp với)
     *   ít nhất một thư mục gốc được phép hay không.
     *   (Lưu ý: `$path` phải là đường dẫn thật đã qua `realpath()`, nếu không có thể bị qua mặt bởi `..`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (string): Đường dẫn thật cần kiểm tra.
     *   - Đầu ra: `bool` — `true` nếu thuộc vùng cho phép, `false` nếu nằm ngoài.
     *
     * Gọi đến đâu:
     *   - Gọi `self::isWithin($path, $root)` cho từng thư mục gốc trong `$this->roots`.
     *
     * Cách hoạt động:
     *   - Bước 1: Duyệt qua từng `$root` trong `$this->roots`.
     *   - Bước 2: Nếu `self::isWithin($path, $root)` đúng -> trả ngay `true`.
     *   - Bước 3: Hết danh sách mà không khớp gốc nào -> trả về `false`.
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
     * Chức năng: Kiểm tra xem đường dẫn hiện tại có phải CHÍNH LÀ một thư mục gốc được phép hay không
     *   (giúp `DirectoryBrowser` biết khi nào đã chạm trần để vô hiệu hóa việc leo lên thư mục cha ngoài vùng phép).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (string): Đường dẫn cần kiểm tra.
     *   - Đầu ra: `bool` — `true` nếu khớp đúng một thư mục gốc trong `$this->roots`, ngược lại `false`.
     *
     * Gọi đến đâu:
     *   - Gọi `in_array()`, `self::normalize()`, `strcasecmp()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra khớp chính xác nhanh bằng `in_array($path, $this->roots, true)`.
     *   - Bước 2: Nếu chưa khớp ngay, duyệt từng `$root`, chuẩn hóa cả hai bằng `self::normalize()`
     *     (bỏ dấu gạch chéo cuối và thống nhất dấu ngăn cách). Trên Windows, so sánh thêm kiểu không phân biệt hoa/thường.
     *   - Bước 3: Không khớp gốc nào -> trả về `false`.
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
     * Chức năng: Chuẩn hóa một đường dẫn về dạng đồng nhất để so sánh chính xác trên mọi hệ điều hành.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (string): Đường dẫn cần chuẩn hóa.
     *   - Đầu ra: `string` — đường dẫn đã đổi `/` sang `DIRECTORY_SEPARATOR` và cắt bỏ dấu phân cách dư ở cuối.
     *
     * Gọi đến đâu:
     *   - Gọi `str_replace()` và `rtrim()` của PHP.
     *
     * Cách hoạt động:
     *   - Bước 1: Đổi toàn bộ ký tự `/` thành `DIRECTORY_SEPARATOR` (`\` trên Windows, `/` trên Linux/macOS).
     *   - Bước 2: Cắt bỏ dấu phân cách ở cuối chuỗi (vd. `/home/user/` -> `/home/user`).
     */
    private static function normalize(string $path): string
    {
        return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }

    /**
     * Chức năng: Kiểm tra `$path` có nằm bên trong thư mục `$root` (hoặc trùng với `$root`) hay không.
     *   Bắt buộc phải có dấu ngăn cách thư mục sau `$root` để tránh lỗi nhận nhầm tiền tố
     *   (ví dụ: `/home/an` KHÔNG được tính là nằm trong `/home/a`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *     + `$path` (string): Đường dẫn cần kiểm tra.
     *     + `$root` (string): Đường dẫn thư mục gốc dùng làm ranh giới.
     *   - Đầu ra: `bool` — `true` nếu `$path` bằng `$root` hoặc là thư mục con của `$root`.
     *
     * Gọi đến đâu:
     *   - Gọi `self::normalize()`, `str_starts_with()`, `strcasecmp()`, `strncasecmp()`, `strlen()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Trường hợp đặc biệt khi `$root` là gốc toàn bộ ổ đĩa Unix (`/`): mọi đường dẫn bắt đầu bằng `/` đều hợp lệ.
     *   - Bước 2: Chuẩn hóa cả `$path` và `$root`; nếu một trong hai rỗng -> trả về `false`.
     *   - Bước 3: Trên Windows (hệ thống tệp không phân biệt chữ hoa/thường, vd. `C:\Users` = `c:\users`),
     *     dùng `strcasecmp` để kiểm tra trùng khớp và `strncasecmp` để kiểm tra tiền tố `$root\`.
     *   - Bước 4: Trên Linux/macOS (phân biệt hoa/thường), kiểm tra `$path === $root` hoặc bắt đầu bằng `$root . DIRECTORY_SEPARATOR`.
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
