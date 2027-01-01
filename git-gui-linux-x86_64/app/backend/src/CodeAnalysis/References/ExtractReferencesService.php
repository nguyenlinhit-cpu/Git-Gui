<?php
/**
 * Làm gì: Chọn cách tìm liên kết phù hợp với PHP, JavaScript, HTML hoặc CSS.
 * Dùng đến:
 * - backend/src/CodeAnalysis/References/ExtractPhpReferencesService.php: tìm các tệp, tên phần xử lý và địa chỉ được mã PHP gọi đến.
 * - backend/src/CodeAnalysis/References/ExtractJsReferencesService.php: tìm các tệp và địa chỉ được mã JavaScript gọi đến.
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;


final class ExtractReferencesService
{
    private readonly ExtractPhpReferencesService $phpExtractor;
    private readonly ExtractJsReferencesService $jsExtractor;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để chọn cách tìm liên kết phù hợp với PHP, JavaScript, HTML hoặc CSS.
     */
    public function __construct(
        ?ExtractPhpReferencesService $phpExtractor = null,
        ?ExtractJsReferencesService $jsExtractor = null,
    ) {
        $this->phpExtractor = $phpExtractor ?? new ExtractPhpReferencesService();
        $this->jsExtractor = $jsExtractor ?? new ExtractJsReferencesService();
    }

    /**
     * Làm gì: Quét nội dung một tệp (hoặc một khối <script>/<style> nhúng bên trong) và đưa ra kết quả danh sách toàn bộ liên kết tìm thấy đã lọc trùng.
     * Cách làm:
     * 1. Nếu nội dung rỗng thì đưa ra kết quả mảng rỗng ngay.
     * 2. Gọi để xóa comment mà vẫn bảo toàn số dòng gốc.
     * 3. Tạo hàm closure push để thống nhất cách viết mọi tham chiếu đẩy vào (bỏ link rỗng/mailto/#, bỏ URL ngoài nếu là loại 'đường dẫn', tính số dòng, chống trùng theo khóa kind:địa chỉ gọi:method:line).
     * 4. Đưa ra kết quả danh sách refs.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     * - backend/src/CodeAnalysis/References/ExtractPhpReferencesService.php: tìm các tệp, tên phần xử lý và địa chỉ được mã PHP gọi đến.
     * - backend/src/CodeAnalysis/References/ExtractJsReferencesService.php: tìm các tệp và địa chỉ được mã JavaScript gọi đến.
     *
     * @return list<array{raw: string, kind: string, edgeType: string, line: int, method: ?string, endpoint: string}>
     */
    public function extract(string $content, string $lang, int $lineOffset = 0): array
    {
        if ($content === '') {
            return [];
        }

        $refs = [];
        $seen = [];
        $text = PathUtils::stripComments($content, $lang);

        // Hàm gom kết quả chung dùng cho tất cả bộ quét con: lọc rác, chuẩn hóa, tính số dòng và khử trùng lặp
        $push = static function (
            string $raw,
            string $kind,
            string $edgeType,
            int $indexOrLine,
            bool $isLine = false,
            array $extra = [],
        ) use (&$refs, &$seen, $text, $lineOffset): void {
            $trimmed = trim($raw);
            // Bỏ qua liên kết rỗng hoặc không phải file/API (ví dụ #anchor, mailto:, tel:, data:, javascript:)
            if ($trimmed === '' || self::isIgnoredScheme($trimmed)) {
                return;
            }
            // Với loại 'path' (tìm file nội bộ), bỏ qua các link dẫn ra trang web bên ngoài hoặc link //cdn...
            if ($kind === 'path' && (PathUtils::isExternalUrl($trimmed) || str_starts_with($trimmed, '//'))) {
                return;
            }

            // Làm sạch chuỗi đích tùy theo từng loại tham chiếu (class PHP, API endpoint, hay đường dẫn file)
            $cleaned = match ($kind) {
                'symbol' => $trimmed,
                'api' => self::normalizeEndpoint($trimmed),
                default => PathUtils::cleanRef($trimmed),
            };
            $endpoint = isset($extra['endpoint']) && $extra['endpoint'] !== '' ? (string) $extra['endpoint'] : $trimmed;
            if ($cleaned === '' && !PathUtils::isExternalUrl($endpoint)) {
                return;
            }

            // Nếu tham số là vị trí byte thì quy đổi sang số dòng thực tế (cộng thêm lineOffset của khối nhúng)
            $line = $isLine ? $indexOrLine : ($lineOffset + PathUtils::lineAt($text, max(0, $indexOrLine)));
            $method = isset($extra['method']) && $extra['method'] !== null && $extra['method'] !== ''
                ? strtoupper((string) $extra['method'])
                : null;
            // Dùng khóa tổ hợp để tránh ghi trùng cùng một liên kết trên cùng một dòng
            $key = "{$kind}:{$endpoint}:" . ($method ?? '') . ":{$line}";
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;

            $refs[] = [
                'raw' => $cleaned !== '' ? $cleaned : $endpoint,
                'kind' => $kind,
                'edgeType' => $edgeType,
                'line' => $line,
                'method' => $method,
                'endpoint' => $endpoint,
            ];
        };

        if ($lang === 'php') {
            $this->phpExtractor->extract($text, $push);
            $this->extractHtmlTags($text, $push);
            $this->extractInlineBlocks($text, $lineOffset, $push);
        } elseif ($lang === 'js') {
            $this->jsExtractor->extract($text, $push);
        } elseif ($lang === 'html') {
            $this->extractHtmlTags($text, $push);
            $this->extractInlineBlocks($text, $lineOffset, $push);
        } elseif ($lang === 'css') {
            $this->extractCssRefs($text, $push);
        }

        return $refs;
    }

    /**
     * Làm gì: Tìm các liên kết nằm trong thẻ HTML: <form action="..." method="..."> và các thẻ tài nguyên/liên kết <script>, <link>, <iframe>, <img>, <source>, <a> có src hoặc href.
     * Cách làm:
     * 1. Quét tất cả thẻ <form...> -> lấy thông tin được giữ action và method (mặc định GET); bỏ qua biểu thức template {{...}} và gỡ phần mã PHP động <?php... ?> nếu có trong chuỗi action.
     * 2. Quét tất cả thẻ <script|link|iframe|img|source|a> có thông tin được giữ src hoặc href, lọc bỏ template {{...}} và mã PHP nhúng rồi đẩy qua push.
     */
    private function extractHtmlTags(string $text, callable $push): void
    {
        // Quét thẻ <form action="..." method="..."> đại diện cho luồng gửi dữ liệu lên server
        if (preg_match_all('/<form\b([^>]*)>/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $attrs = $m[1][0];
                if (!preg_match('/\baction\s*=\s*[\'"]([^\'"]+)[\'"]/i', $attrs, $actM)) {
                    continue;
                }
                $raw = $actM[1];
                // Bỏ qua đường dẫn động kiểu template engine (Vue/Blade/Twig: {{ url }})
                if (str_contains($raw, '{{')) {
                    continue;
                }
                // Nếu action có xen lẫn thẻ mã PHP động thì bóc phần thẻ PHP để giữ lại phần đường dẫn tĩnh
                if (str_contains($raw, '<?')) {
                    $raw = trim((string) preg_replace('/<\?(?:php|=)?.*?\?>/is', '', $raw));
                }
                if ($raw === '') {
                    continue;
                }
                $method = preg_match('/\bmethod\s*=\s*[\'"]([A-Za-z]+)[\'"]/i', $attrs, $methM)
                    ? strtoupper($methM[1])
                    : 'GET';
                $push($raw, 'api', 'html-form', $m[0][1], false, ['method' => $method, 'endpoint' => $raw]);
            }
        }

        // Quét các thẻ nhúng tài nguyên hoặc chuyển trang qua thuộc tính src / href
        if (preg_match_all('/<(?:script|link|iframe|img|source|a)\b[^>]*(?:src|href)\s*=\s*[\'"]([^\'"]+)[\'"]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $raw = $m[1][0];
                if (str_contains($raw, '{{')) {
                    continue;
                }
                if (str_contains($raw, '<?')) {
                    $raw = trim((string) preg_replace('/<\?(?:php|=)?.*?\?>/is', '', $raw));
                }
                if ($raw === '') {
                    continue;
                }
                $push($raw, 'path', 'html-link', $m[0][1]);
            }
        }
    }

    /**
     * Làm gì: Đọc mã xử lý và giao diện viết ngay trong một trang HTML hoặc PHP.
     * Cách làm:
     * 1. Tìm các vùng JavaScript và CSS nằm trong trang.
     * 2. Giữ đúng vị trí dòng rồi nhờ phần đọc tương ứng tìm liên kết bên trong.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     */
    private function extractInlineBlocks(string $text, int $lineOffset, callable $push): void
    {
        $blocks = [
            ['/<script\b[^>]*>(.*?)<\/script>/is', 'js'],
            ['/<style\b[^>]*>(.*?)<\/style>/is', 'css'],
        ];
        foreach ($blocks as [$pattern, $blockLang]) {
            if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches as $blk) {
                // Tính số dòng bắt đầu ngay sau dấu '>' của thẻ mở <script ...> hoặc <style ...>
                $gtPos = strpos($blk[0][0], '>');
                $startLine = $lineOffset + PathUtils::lineAt($text, $blk[0][1] + ($gtPos === false ? 0 : $gtPos) + 1) - 1;
                foreach ($this->extract($blk[1][0], $blockLang, $startLine) as $r) {
                    $push($r['endpoint'] !== '' ? $r['endpoint'] : $r['raw'], $r['kind'], $r['edgeType'], $r['line'], true, [
                        'method' => $r['method'],
                        'endpoint' => $r['endpoint'],
                    ]);
                }
            }
        }
    }

    /**
     * Làm gì: Trích xuất các liên kết trong mã nguồn CSS/SCSS/SASS/LESS gồm lệnh @import/@use/@forward và đường dẫn tài nguyên (ảnh nền, font chữ...).
     * Cách làm:
     * 1. Quét @import, @use, @forward (hỗ trợ cả dạng @import và @import '...').
     * 2. Quét các biểu thức để bắt liên kết tới tệp hình ảnh hoặc font.
     */
    private function extractCssRefs(string $text, callable $push): void
    {
        if (preg_match_all('/@(?:import|use|forward)\s+(?:url\(\s*)?[\'"]([^\'"]+)[\'"]\s*\)?/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'css-import', $m[0][1]);
            }
        }
        if (preg_match_all('/url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'css-asset', $m[0][1]);
            }
        }
    }

    /**
     * Làm gì: Kiểm tra xem một chuỗi tham chiếu có thuộc các giao thức/liên kết không cần phân tích phụ thuộc hay không (ví dụ neo #top, mailto:, tel:, dữ liệu:, javascript:).
     */
    private static function isIgnoredScheme(string $ref): bool
    {
        $r = trim($ref);
        return $r === '' || str_starts_with($r, '#') || preg_match('/^(?:mailto|tel|data|javascript):/i', $r) === 1;
    }

    /**
     * Làm gì: Làm sạch chuỗi đường dẫn API địa chỉ gọi (bỏ query string ?a=1, bỏ phần biến động JS ${id}, bỏ thẻ PHP nhúng <?php... ?>, gom nhiều dấu / liền nhau và bỏ dấu / dư ở cuối).
     * Cách làm:
     * 1. Bỏ phần ?query và #mã nhận diện.
     * 2. Xóa các đoạn nội suy biến JS ${...} và mã PHP <?...?>.
     * 3. Thay nhiều dấu / liên tiếp thành 1 dấu /, bỏ dấu / ở cuối chuỗi rồi cắt khoảng trắng thừa.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     */
    private static function normalizeEndpoint(string $raw): string
    {
        $cleaned = PathUtils::cleanRef($raw);
        $cleaned = (string) preg_replace('/\$\{[^}]*\}/', '', $cleaned);
        $cleaned = (string) preg_replace('/<\?(?:php|=)?.*?\?>/is', '', $cleaned);
        $cleaned = (string) preg_replace('/\/+/', '/', $cleaned);
        $cleaned = (string) preg_replace('/\/$/', '', $cleaned);
        return trim($cleaned);
    }
}
