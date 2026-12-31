<?php
/**
 * Làm gì: Làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\Paths;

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
     * Làm gì: Thống nhất cách viết một đường dẫn bất kỳ (Windows hay Linux, có chứa./ hoặc../) về dạng tương đối chuẩn chỉ dùng dấu /, không có / dư ở đầu.
     * Cách làm:
     * 1. Đổi toàn bộ dấu gạch ngược \ (Windows) thành / và bỏ các dấu / đầu chuỗi.
     * 2. Tách theo dấu / và dùng ngăn xếp out: bỏ qua đoạn rỗng và., gặp.. thì lùi lại 1 cấp (array_pop), còn lại thì đẩy vào out.
     * 3. Ghép các đoạn hợp lệ lại bằng dấu / rồi đưa ra kết quả.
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
     * Làm gì: Lấy phần đường dẫn thư mục cha của một đường dẫn thống nhất cách viết (tương tự dirname nhưng luôn dùng / và đưa ra kết quả '' cho tệp ở gốc).
     */
    public static function dirname(string $path): string
    {
        $idx = strrpos($path, '/');
        return $idx === false ? '' : substr($path, 0, $idx);
    }

    /**
     * Làm gì: Lấy phần tên tệp (hoặc tên thư mục cuối cùng) từ một đường dẫn thống nhất cách viết.
     */
    public static function basename(string $path): string
    {
        $idx = strrpos($path, '/');
        return $idx === false ? $path : substr($path, $idx + 1);
    }

    /**
     * Làm gì: Kiểm tra xem một tệp có phải tệp nhị phân (ảnh, font, tệp nén, âm thanh, video, thực thi...) hay không dựa vào đuôi mở rộng của tên tệp.
     * Cách làm:
     * 1. Lấy tên tệp, tìm dấu. cuối cùng (bỏ qua tệp không có đuôi hoặc tệp ẩn dạng.gitignore có dấu. ở vị trí 0).
     * 2. Chuyển đuôi tệp sang chữ thường và tra cứu trong self::BINARY_EXTENSIONS.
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
     * Làm gì: Nhận diện nhóm ngôn ngữ lập trình của một tệp (php, js, html, css, sql, hoặc other) dựa vào đuôi tệp.
     * Cách làm:
     * 1. Tách phần đuôi sau dấu. cuối cùng; nếu không có đuôi thì đưa ra kết quả 'other'.
     * 2. Ánh xạ các đuôi tệp tương đồng về đúng nhóm (ví dụ.ts,.tsx,.jsx,.mjs cùng nhóm 'js';.scss,.less cùng nhóm 'css';.vue,.svelte cùng nhóm 'html').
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
     * Làm gì: Thay thế toàn bộ ký tự trong một chuỗi bằng dấu cách ( ) NHƯNG giữ nguyên tất cả ký tự xuống dòng (\n).
     */
    public static function blankPreservingNewlines(string $str): string
    {
        return (string) preg_replace('/[^\n]/', ' ', $str);
    }

    /**
     * Làm gì: Bỏ nội dung chú thích để không nhầm thành lời gọi thật.
     * Cách làm:
     * 1. Chọn dấu chú thích phù hợp với loại tệp đang đọc.
     * 2. Thay nội dung chú thích nhưng giữ dấu xuống dòng để vị trí kết quả không bị lệch.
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

        // Giữ dấu xuống dòng để vị trí tìm thấy vẫn khớp số dòng trong tệp gốc.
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
     * Làm gì: Tính số dòng tương ứng với một vị trí trong nội dung tệp.
     * Cách làm:
     * 1. Lấy phần văn bản đứng trước vị trí cần tìm.
     * 2. Đếm dấu xuống dòng rồi cộng dòng đầu tiên.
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
     * Làm gì: Kiểm tra xem một chuỗi tham chiếu có phải địa chỉ URL bên ngoài (bắt đầu bằng http://, https://, ws://, hoặc wss://) hay không.
     */
    public static function isExternalUrl(?string $ref): bool
    {
        return preg_match('/^(?:https?|wss?):\/\//i', trim((string) ($ref ?? ''))) === 1;
    }

    /**
     * Làm gì: Cắt bỏ phần thông tin đưa vào tìm trong dữ liệu (?a=1&b=2) và phần neo (#section) ra khỏi một đường dẫn tham chiếu để lấy phần đường dẫn tệp sạch.
     * Cách làm:
     * 1. Cắt khoảng trắng, tách chuỗi tại ký tự ? hoặc # đầu tiên và đưa ra kết quả phần phía trước.
     */
    public static function cleanRef(string $ref): string
    {
        $trimmed = trim($ref);
        $parts = preg_split('/[?#]/', $trimmed, 2);
        return trim($parts[0] ?? '');
    }

    /**
     * Làm gì: Kiểm tra xem một đường dẫn tệp/thư mục đã thống nhất cách viết có nằm trong danh sách thư mục cần bỏ qua (như node_modules,.git, vendor, dist, build, target...) hay không.
     * Cách làm:
     * 1. Nếu chuỗi rỗng thì coi như bị bỏ qua (đúng).
     * 2. Tách đường dẫn theo dấu / và kiểm tra từng đoạn; hễ có đoạn nào nằm trong IGNORED_DIRS thì đưa ra kết quả đúng ngay.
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
