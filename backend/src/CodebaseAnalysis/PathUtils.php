<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "hộp đồ nghề dùng chung" (utility tĩnh) cho toàn bộ mô-đun phân
 * tích mã nguồn. Thay vì mỗi dịch vụ tự viết lại cách xử lý đường dẫn hay xóa
 * comment, tất cả đều dùng chung các hàm nhỏ, gọn và nhất quán tại đây:
 *   - Chuẩn hóa đường dẫn dạng POSIX (`a/b/c`), xử lý `.` và `..`, tách tên thư
 *     mục (`dirname`) và tên file (`basename`).
 *   - Nhận diện file nhị phân (ảnh, font, nén, video...) và đoán ngôn ngữ lập
 *     trình (`php`, `js`, `html`, `css`, `sql`, `other`) theo phần mở rộng.
 *   - Lọc bỏ các thư mục phụ thuộc/rác (`node_modules`, `.git`, `vendor`, `dist`...).
 *   - Xóa chú thích (comment) trong code nhưng vẫn giữ nguyên số dòng gốc để
 *     quy đổi vị trí byte sang số dòng 1-based chính xác tuyệt đối.
 *   - Kiểm tra URL bên ngoài (`http://`, `https://`, `ws://`, `wss://`) và cắt
 *     bỏ phần `?query` / `#hash` khỏi đường dẫn tham chiếu.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: Hầu như toàn bộ các lớp còn lại trong `backend/src/CodebaseAnalysis/`
 *   (`AnalyzeCodebaseService`, `ExtractReferencesService`, `ExtractJsReferencesService`,
 *   `ExtractPhpReferencesService`, `FolderRegistry`, `GraphBuilder`, `LinkGlobalJsService`,
 *   `LinkSqlQueriesService`, `ParseSqlSchemaService`, `ResolveReferenceService`,
 *   `ScanDirectoryService`, `SqlParserUtils`).
 * - Gọi tới: Chỉ dùng các hàm chuẩn có sẵn của PHP (không phụ thuộc lớp nào khác).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Tập hợp các hằng số tra cứu nhanh (`BINARY_EXTENSIONS`, `IGNORED_DIRS`,
 * `EDGE_TYPE_LABELS`) và 11 hàm `public static` thuần túy (stateless — không
 * lưu trạng thái), nhận chuỗi đầu vào và trả về kết quả đã xử lý.
 * ============================================================================
 */

namespace App\CodebaseAnalysis;

// Path, language, binary detection, and comment-stripping utilities for codebase analysis.
final class PathUtils
{
    /** @var array<string, true> */
    public const BINARY_EXTENSIONS = [
        'png' => true, 'jpg' => true, 'jpeg' => true, 'gif' => true, 'webp' => true,
        'ico' => true, 'bmp' => true, 'avif' => true, 'tif' => true, 'tiff' => true, 'psd' => true,
        'woff' => true, 'woff2' => true, 'ttf' => true, 'otf' => true, 'eot' => true,
        'pdf' => true, 'zip' => true, 'tar' => true, 'gz' => true, 'tgz' => true,
        'bz2' => true, '7z' => true, 'rar' => true,
        'mp3' => true, 'mp4' => true, 'wav' => true, 'ogg' => true, 'webm' => true,
        'mov' => true, 'avi' => true, 'mkv' => true,
        'exe' => true, 'dll' => true, 'so' => true, 'dylib' => true, 'bin' => true,
        'wasm' => true, 'sqlite' => true, 'db' => true, 'pyc' => true, 'class' => true, 'jar' => true,
    ];

    /** @var array<string, true> */
    public const IGNORED_DIRS = [
        'node_modules' => true, '.git' => true, '.svn' => true, '.hg' => true, 'target' => true,
        'vendor' => true, 'dist' => true, 'build' => true, '.next' => true,
        '.nuxt' => true, '.cache' => true, '__pycache__' => true, 'coverage' => true,
    ];

    /** @var array<string, string> */
    public const EDGE_TYPE_LABELS = [
        'api-call' => 'API',
        'html-form' => 'Form',
        'php-include' => 'include',
        'php-use' => 'use',
        'php-class' => 'class',
        'php-redirect' => 'redirect',
        'js-import' => 'import',
        'js-call' => 'call',
        'js-fetch' => 'fetch',
        'html-link' => 'link',
        'css-import' => '@import',
        'css-asset' => 'asset',
        'db-fk' => 'FK',
        'db-view' => 'VIEW',
        'sql-ddl' => 'SQL DDL',
        'sql-query' => 'SQL',
    ];

    /**
     * Chức năng: Chuẩn hóa một đường dẫn bất kỳ (Windows hay Linux, có chứa `./` hoặc `../`) về dạng tương đối chuẩn chỉ dùng dấu `/`, không có `/` dư ở đầu.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $path (chuỗi đường dẫn cần chuẩn hóa, có thể null).
     * - Đầu ra: Chuỗi đường dẫn sạch dạng `folder/sub/file.php` (hoặc rỗng `''`).
     * Gọi đến đâu: Hàm PHP `str_replace()`, `ltrim()`, `explode()`, `array_pop()`, `implode()`.
     * Cách hoạt động:
     * - Bước 1: Đổi toàn bộ dấu gạch ngược `\` (Windows) thành `/` và bỏ các dấu `/` đầu chuỗi.
     * - Bước 2: Tách theo dấu `/` và dùng ngăn xếp `$out`: bỏ qua đoạn rỗng và `.`, gặp `..` thì lùi lại 1 cấp (`array_pop`), còn lại thì đẩy vào `$out`.
     * - Bước 3: Ghép các đoạn hợp lệ lại bằng dấu `/` rồi trả về.
     */
    public static function normalizePath(?string $path): string
    {
        $normalized = str_replace('\\', '/', (string) ($path ?? ''));
        $normalized = ltrim($normalized, '/');
        $parts = explode('/', $normalized);
        $out = [];

        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                // Gặp '..' thì quay lên 1 cấp thư mục (không cho vượt quá thư mục gốc dự án)
                if ($out !== []) {
                    array_pop($out);
                }
            } else {
                $out[] = $part;
            }
        }

        return implode('/', $out);
    }

    /**
     * Chức năng: Lấy phần đường dẫn thư mục cha của một đường dẫn chuẩn hóa (tương tự `dirname` nhưng luôn dùng `/` và trả về `''` cho file ở gốc).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $path (đường dẫn dạng `a/b/c.php` hoặc `app.php`).
     * - Đầu ra: Đường dẫn thư mục cha (`a/b`), hoặc chuỗi rỗng `''` nếu không có dấu `/`.
     * Gọi đến đâu: Hàm PHP `strrpos()`, `substr()`.
     * Cách hoạt động:
     * - Bước 1: Tìm vị trí dấu `/` cuối cùng; nếu không có thì trả về `''`, ngược lại cắt từ đầu đến ngay trước dấu `/` đó.
     */
    public static function dirname(string $path): string
    {
        $idx = strrpos($path, '/');
        return $idx === false ? '' : substr($path, 0, $idx);
    }

    /**
     * Chức năng: Lấy phần tên file (hoặc tên thư mục cuối cùng) từ một đường dẫn chuẩn hóa.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $path (đường dẫn dạng `a/b/c.php` hoặc `app.php`).
     * - Đầu ra: Tên mục cuối cùng (ví dụ `c.php` hoặc `app.php`).
     * Gọi đến đâu: Hàm PHP `strrpos()`, `substr()`.
     * Cách hoạt động:
     * - Bước 1: Tìm vị trí dấu `/` cuối cùng; nếu không có thì trả về nguyên chuỗi, ngược lại cắt từ ngay sau dấu `/` đến hết.
     */
    public static function basename(string $path): string
    {
        $idx = strrpos($path, '/');
        return $idx === false ? $path : substr($path, $idx + 1);
    }

    /**
     * Chức năng: Kiểm tra xem một file có phải file nhị phân (ảnh, font, file nén, âm thanh, video, thực thi...) hay không dựa vào đuôi mở rộng của tên file.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $filePath (đường dẫn hoặc tên file).
     * - Đầu ra: `true` nếu đuôi file nằm trong bảng `self::BINARY_EXTENSIONS`, ngược lại `false`.
     * Gọi đến đâu: self::basename(), hằng số `self::BINARY_EXTENSIONS`.
     * Cách hoạt động:
     * - Bước 1: Lấy tên file, tìm dấu `.` cuối cùng (bỏ qua file không có đuôi hoặc file ẩn dạng `.gitignore` có dấu `.` ở vị trí 0).
     * - Bước 2: Chuyển đuôi file sang chữ thường và tra cứu O(1) trong `self::BINARY_EXTENSIONS`.
     */
    public static function isBinaryFile(string $filePath): bool
    {
        $base = self::basename($filePath);
        $dot = strrpos($base, '.');
        if ($dot === false || $dot <= 0) {
            return false;
        }
        $ext = strtolower(substr($base, $dot + 1));
        return isset(self::BINARY_EXTENSIONS[$ext]);
    }

    /**
     * Chức năng: Nhận diện nhóm ngôn ngữ lập trình của một file (`php`, `js`, `html`, `css`, `sql`, hoặc `other`) dựa vào đuôi file.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $filePath (đường dẫn hoặc tên file).
     * - Đầu ra: Chuỗi mã ngôn ngữ (`'php'`, `'js'`, `'html'`, `'css'`, `'sql'`, hoặc `'other'`).
     * Gọi đến đâu: self::basename(), hàm PHP `strrpos()`, `strtolower()`, `substr()`.
     * Cách hoạt động:
     * - Bước 1: Tách phần đuôi sau dấu `.` cuối cùng; nếu không có đuôi thì trả về `'other'`.
     * - Bước 2: Ánh xạ các đuôi file tương đồng về đúng nhóm (ví dụ `.ts`, `.tsx`, `.jsx`, `.mjs` cùng nhóm `'js'`; `.scss`, `.less` cùng nhóm `'css'`; `.vue`, `.svelte` cùng nhóm `'html'`).
     */
    public static function detectLanguage(string $filePath): string
    {
        $base = self::basename($filePath);
        $dot = strrpos($base, '.');
        if ($dot === false || $dot <= 0) {
            return 'other';
        }
        $ext = strtolower(substr($base, $dot + 1));

        return match ($ext) {
            'php', 'phtml', 'inc' => 'php',
            'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx' => 'js',
            'html', 'htm', 'vue', 'svelte' => 'html',
            'css', 'scss', 'sass', 'less' => 'css',
            'sql' => 'sql',
            default => 'other',
        };
    }

    /**
     * Chức năng: Thay thế toàn bộ ký tự trong một chuỗi bằng dấu cách (` `) NHƯNG giữ nguyên tất cả ký tự xuống dòng (`\n`). Kỹ thuật này giúp xóa sạch comment mà không làm xê dịch số dòng gốc của file.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $str (đoạn chuỗi comment cần che trắng).
     * - Đầu ra: Chuỗi có cùng số dòng và cùng độ dài byte (với ASCII) nhưng mọi nội dung đều là khoảng trắng.
     * Gọi đến đâu: Hàm PHP `preg_replace()`.
     * Cách hoạt động:
     * - Bước 1: Dùng regex `/[^\n]/` thay mọi ký tự khác `\n` bằng một dấu cách.
     */
    public static function blankPreservingNewlines(string $str): string
    {
        return (string) preg_replace('/[^\n]/', ' ', $str);
    }

    /**
     * Chức năng: Xóa bỏ chú thích (comment) trong mã nguồn HTML, PHP, JS hoặc CSS nhưng vẫn giữ nguyên số lượng dòng và vị trí dòng để không bắt nhầm đoạn code đang bị comment.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $code (nội dung mã nguồn gốc), $lang (ngôn ngữ: `'html'` hoặc ngôn ngữ kiểu C như `'php'`, `'js'`, `'css'`).
     * - Đầu ra: Chuỗi mã nguồn đã thay comment bằng khoảng trắng (giữ nguyên `\n`).
     * Gọi đến đâu: self::blankPreservingNewlines(), hàm PHP `preg_replace_callback()`.
     * Cách hoạt động:
     * - Bước 1: Nếu là `'html'`, che trắng mọi comment HTML `<!-- ... -->` bằng `blankPreservingNewlines()` và trả về ngay.
     * - Bước 2: Với PHP/JS/CSS, đầu tiên che trắng các comment khối nhiều dòng (mở bằng gạch-sao và đóng bằng sao-gạch).
     * - Bước 3: Sau đó che trắng các comment một dòng bắt đầu bằng `//` — chú ý loại trừ trường hợp ngay trước `//` là dấu `:` (như `https://...`) hoặc `\` để không làm hỏng URL.
     */
    public static function stripComments(string $code, string $lang): string
    {
        if ($lang === 'html') {
            return (string) preg_replace_callback(
                '/<!--.*?-->/s',
                static fn (array $m): string => self::blankPreservingNewlines($m[0]),
                $code,
            );
        }

        // Preserve newlines so regex match byte offsets map 1:1 to original 1-based line numbers
        $noBlock = (string) preg_replace_callback(
            '/\/\*.*?\*\//s',
            static fn (array $m): string => self::blankPreservingNewlines($m[0]),
            $code,
        );

        // Bỏ qua '//' đứng sau ':' (ví dụ https://) hoặc '\' để không xóa nhầm chuỗi địa chỉ web
        return (string) preg_replace_callback(
            '/(^|[^:\\\\])(\/\/[^\n]*)/',
            static fn (array $m): string => $m[1] . str_repeat(' ', strlen($m[2])),
            $noBlock,
        );
    }

    /**
     * Chức năng: Quy đổi một vị trí byte (offset) trong văn bản thành số thứ tự dòng (đánh số từ dòng 1 như trong trình soạn thảo code).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (nội dung văn bản), $byteOffset (vị trí byte cần xác định dòng).
     * - Đầu ra: Số nguyên dương đại diện cho số dòng (bắt đầu từ 1).
     * Gọi đến đâu: Hàm PHP `min()`, `strlen()`, `substr_count()`.
     * Cách hoạt động:
     * - Bước 1: Nếu `$byteOffset <= 0` trả về dòng 1.
     * - Bước 2: Giới hạn offset không vượt quá độ dài chuỗi rồi đếm số ký tự xuống dòng `\n` xuất hiện trước vị trí đó, cộng thêm 1.
     */
    public static function lineAt(string $text, int $byteOffset): int
    {
        if ($byteOffset <= 0) {
            return 1;
        }
        $clamped = min($byteOffset, strlen($text));
        return substr_count($text, "\n", 0, $clamped) + 1;
    }

    /**
     * Chức năng: Kiểm tra xem một chuỗi tham chiếu có phải địa chỉ URL bên ngoài (bắt đầu bằng `http://`, `https://`, `ws://`, hoặc `wss://`) hay không.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $ref (chuỗi đường dẫn/URL, có thể null).
     * - Đầu ra: `true` nếu là URL ngoài; ngược lại `false`.
     * Gọi đến đâu: Hàm PHP `preg_match()`, `trim()`.
     * Cách hoạt động:
     * - Bước 1: Cắt khoảng trắng hai đầu rồi kiểm tra tiền tố giao thức `http(s)://` hoặc `ws(s)://` không phân biệt hoa thường.
     */
    public static function isExternalUrl(?string $ref): bool
    {
        return preg_match('/^(?:https?|wss?):\/\//i', trim((string) ($ref ?? ''))) === 1;
    }

    /**
     * Chức năng: Cắt bỏ phần tham số truy vấn (`?a=1&b=2`) và phần neo (`#section`) ra khỏi một đường dẫn tham chiếu để lấy phần đường dẫn file sạch.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $ref (chuỗi đường dẫn thô, ví dụ `/router.php?mode=live#top`).
     * - Đầu ra: Chuỗi đường dẫn đã bỏ `?` và `#` (ví dụ `/router.php`).
     * Gọi đến đâu: Hàm PHP `trim()`, `preg_split()`.
     * Cách hoạt động:
     * - Bước 1: Cắt khoảng trắng, tách chuỗi tại ký tự `?` hoặc `#` đầu tiên và trả về phần phía trước.
     */
    public static function cleanRef(string $ref): string
    {
        $trimmed = trim($ref);
        $parts = preg_split('/[?#]/', $trimmed, 2);
        return trim($parts[0] ?? '');
    }

    /**
     * Chức năng: Kiểm tra xem một đường dẫn file/thư mục đã chuẩn hóa có nằm trong danh sách thư mục cần bỏ qua (như `node_modules`, `.git`, `vendor`, `dist`, `build`, `target`...) hay không.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $normalizedPath (đường dẫn đã chuẩn hóa dạng `a/b/c`).
     * - Đầu ra: `true` nếu đường dẫn rỗng hoặc có bất kỳ cấp thư mục nào nằm trong `self::IGNORED_DIRS`; ngược lại `false`.
     * Gọi đến đâu: Hàm PHP `explode()`, hằng số `self::IGNORED_DIRS`.
     * Cách hoạt động:
     * - Bước 1: Nếu chuỗi rỗng thì coi như bị bỏ qua (`true`).
     * - Bước 2: Tách đường dẫn theo dấu `/` và kiểm tra từng đoạn; hễ có đoạn nào nằm trong `IGNORED_DIRS` thì trả về `true` ngay.
     */
    public static function isIgnoredPath(string $normalizedPath): bool
    {
        if ($normalizedPath === '') {
            return true;
        }
        foreach (explode('/', $normalizedPath) as $segment) {
            if (isset(self::IGNORED_DIRS[$segment])) {
                return true;
            }
        }
        return false;
    }
}
