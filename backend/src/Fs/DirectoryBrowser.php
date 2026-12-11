<?php

declare(strict_types=1);

namespace App\Fs;

use App\Git\GitException;

/*
 * "TRÌNH DUYỆT THƯ MỤC" phía máy chủ — phục vụ hộp thoại "Chọn thư mục…" trên trang web.
 *
 * Vì lý do bảo mật, trình duyệt web không cho trang web biết đường dẫn thật của thư mục trên máy.
 * Nên máy chủ tự liệt kê các thư mục con để người dùng bấm vào từng cấp, giống File Explorer.
 * Chỉ hiện thư mục nằm trong vùng được phép (do PathGuard canh giữ).
 */
final class DirectoryBrowser
{
    // Hiện tối đa 1000 thư mục con, để thư mục quá lớn không làm trang web bị đơ.
    public const MAX_ENTRIES = 1000;

    // Nhận "người gác cổng" PathGuard để biết thư mục nào được phép xem.
    public function __construct(private readonly PathGuard $guard)
    {
    }

    /**
     * Liệt kê các thư mục con của $path.
     *
     * - Không truyền $path: trả về danh sách các thư mục gốc được phép (điểm xuất phát).
     * - Có $path: kiểm tra được phép -> đọc nội dung -> chỉ giữ thư mục con (bỏ file, bỏ thư mục ẩn,
     *   bỏ lối tắt trỏ ra ngoài vùng cho phép) -> sắp xếp theo tên -> đánh dấu cái nào là repo git.
     *
     * Kết quả gồm: thư mục hiện tại, thư mục cha (để nút "Lên"), có phải repo không,
     * danh sách thư mục con, và "truncated" = true nếu bị cắt bớt vì quá 1000 mục.
     *
     * @return array{
     *     path: ?string,
     *     parent: ?string,
     *     isRepository: bool,
     *     entries: list<array{name: string, path: string, isRepository: bool}>,
     *     truncated: bool
     * }
     * @throws GitException khi thư mục không hợp lệ, nằm ngoài vùng cho phép hoặc không đọc được
     */
    public function list(?string $path = null): array
    {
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

        // Kiểm tra thư mục có được phép xem không (không được thì PathGuard báo lỗi), rồi đọc nội dung.
        $dir = $this->guard->resolve($path);
        $names = @scandir($dir);
        if ($names === false) {
            throw new GitException("Không đọc được thư mục: {$dir}");
        }

        $entries = [];
        $truncated = false;
        foreach ($names as $name) {
            // Bỏ qua thư mục ẩn (.git, .cache, ...).
            if ($name === '' || $name[0] === '.') {
                continue;
            }
            // rtrim để thư mục gốc '/' không sinh ra '//etc'.
            $child = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
            if (!is_dir($child)) {
                continue;
            }
            // "Symlink" = lối tắt trỏ tới thư mục khác. Lối tắt trỏ ra ngoài vùng cho phép thì không hiện.
            $real = realpath($child);
            if ($real === false || !$this->guard->contains($real)) {
                continue;
            }
            if (count($entries) >= self::MAX_ENTRIES) {
                $truncated = true;
                break;
            }
            $entries[] = ['name' => $name, 'path' => $child, 'isRepository' => self::looksLikeRepository($child)];
        }

        // Sắp xếp theo tên, không phân biệt hoa/thường, và "tự nhiên" (thu-muc-2 đứng trước thu-muc-10).
        usort($entries, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        // Thư mục cha nằm ngoài vùng cho phép thì "lên" là quay về danh sách gốc (parent = null).
        // Vd. gốc dự án nằm trong home thì vẫn lên được home.
        $up = dirname($dir);
        $parent = $up !== $dir && $this->guard->contains($up) ? $up : null;

        return [
            'path' => $dir,
            'parent' => $parent,
            'isRepository' => self::looksLikeRepository($dir),
            'entries' => $entries,
            'truncated' => $truncated,
        ];
    }

    // Đoán nhanh thư mục có phải repo git không: xem bên trong có ".git" không
    // (thường là thư mục; trường hợp đặc biệt là file). Không chạy git cho từng mục vì sẽ rất chậm.
    private static function looksLikeRepository(string $dir): bool
    {
        return @file_exists(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '.git');
    }
}
