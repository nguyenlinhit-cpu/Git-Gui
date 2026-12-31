<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "bộ điều phối trích xuất liên kết đa ngôn ngữ".
 * Khi đưa nội dung một file bất kỳ (PHP, JS, HTML hoặc CSS) vào đây, file này
 * sẽ gỡ bỏ chú thích (comment), phân loại xem file thuộc ngôn ngữ nào rồi giao
 * cho đúng bộ phân tích tương ứng (kể cả khi file PHP hoặc HTML có nhúng đoạn
 * `<script>` hay `<style>` ở bên trong). Sau đó nó lọc trùng, chuẩn hóa và trả
 * về danh sách liên kết thống nhất kèm số dòng chính xác.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `AnalyzeCodebaseService::resolveCodeDependencies()`.
 * - Gọi tới:
 *   + `ExtractPhpReferencesService::extract()`: Trích xuất liên kết từ mã PHP.
 *   + `ExtractJsReferencesService::extract()`: Trích xuất liên kết từ mã JS/TS.
 *   + `PathUtils::stripComments()`, `PathUtils::isExternalUrl()`, `PathUtils::cleanRef()`, `PathUtils::lineAt()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Bỏ comment trong mã nguồn (nhưng giữ nguyên số dòng) để tránh bắt nhầm code đang bị comment.
 * Bước 2: Định nghĩa hàm gom kết quả chung `$push` chịu trách nhiệm lọc giao thức rác (`mailto:`, `#`, `javascript:`), chuẩn hóa đường dẫn/endpoint, tính số dòng và khử trùng lặp.
 * Bước 3: Dựa theo ngôn ngữ (`php`, `js`, `html`, `css`), gọi bộ trích xuất phù hợp; riêng file PHP/HTML còn quét thêm thẻ HTML và đệ quy vào các khối `<script>`/`<style>` nhúng bên trong.
 * Bước 4: Trả về danh sách tham chiếu đã chuẩn hóa cho `AnalyzeCodebaseService`.
 * ============================================================================
 */

namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;

// Orchestrates reference extraction across PHP, JS, HTML, CSS, and inline script/style blocks.
final class ExtractReferencesService
{
    private readonly ExtractPhpReferencesService $phpExtractor;
    private readonly ExtractJsReferencesService $jsExtractor;

    /**
     * Chức năng: Khởi tạo bộ điều phối trích xuất liên kết với 2 bộ phân tích chuyên biệt cho PHP và JS.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $phpExtractor và $jsExtractor (tùy chọn, để null sẽ tự tạo mới mặc định).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo đối tượng).
     * Gọi đến đâu: Khởi tạo mới ExtractPhpReferencesService và ExtractJsReferencesService nếu cần.
     * Cách hoạt động:
     * - Bước 1: Gán từng dịch vụ con vào thuộc tính readonly (tự khởi tạo nếu tham số truyền vào là null).
     */
    public function __construct(
        ?ExtractPhpReferencesService $phpExtractor = null,
        ?ExtractJsReferencesService $jsExtractor = null,
    ) {
        $this->phpExtractor = $phpExtractor ?? new ExtractPhpReferencesService();
        $this->jsExtractor = $jsExtractor ?? new ExtractJsReferencesService();
    }

    /**
     * Chức năng: Quét nội dung một file (hoặc một khối `<script>`/`<style>` nhúng bên trong) và trả về danh sách toàn bộ liên kết tìm thấy đã lọc trùng.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $content: Chuỗi nội dung mã nguồn cần quét.
     *   + $lang: Ngôn ngữ của đoạn mã (`php`, `js`, `html`, `css`, ...).
     *   + $lineOffset: Độ lệch số dòng (bằng 0 với file gốc; > 0 khi gọi đệ quy cho đoạn `<script>`/`<style>` nằm giữa file HTML/PHP).
     * - Đầu ra: Danh sách các mảng tham chiếu, mỗi phần tử gồm `raw`, `kind`, `edgeType`, `line`, `method`, `endpoint`.
     * Gọi đến đâu:
     * - PathUtils::stripComments(), PathUtils::isExternalUrl(), PathUtils::cleanRef(), PathUtils::lineAt(),
     * - self::isIgnoredScheme(), self::normalizeEndpoint(),
     * - $this->phpExtractor->extract(), $this->jsExtractor->extract(),
     * - $this->extractHtmlTags(), $this->extractInlineBlocks(), $this->extractCssRefs().
     * Cách hoạt động:
     * - Bước 1: Nếu nội dung rỗng thì trả về mảng rỗng ngay.
     * - Bước 2: Gọi `PathUtils::stripComments()` để xóa comment mà vẫn bảo toàn số dòng gốc.
     * - Bước 3: Tạo hàm closure `$push` để chuẩn hóa mọi tham chiếu đẩy vào (bỏ link rỗng/mailto/#, bỏ URL ngoài nếu là loại `'path'`, tính số dòng, chống trùng theo khóa `kind:endpoint:method:line`).
     * - Bước 4: Rẽ nhánh theo `$lang`:
     *   + `php`: quét PHP + thẻ HTML + khối `<script>`/`<style>` nhúng (vì file PHP hay trộn HTML view).
     *   + `js`: quét JS/TS.
     *   + `html`: quét thẻ HTML + khối `<script>`/`<style>` nhúng.
     *   + `css`: quét `@import`/`@use`/`url(...)`.
     * - Bước 5: Trả về danh sách `$refs`.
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
     * Chức năng: Tìm các liên kết nằm trong thẻ HTML: `<form action="..." method="...">` và các thẻ tài nguyên/liên kết `<script>`, `<link>`, `<iframe>`, `<img>`, `<source>`, `<a>` có `src` hoặc `href`.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (nội dung HTML hoặc PHP view đã bỏ comment), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy thẻ `<form>` dưới dạng `'api'` (`html-form`) và các thẻ `src`/`href` dưới dạng `'path'` (`html-link`).
     * Gọi đến đâu: Hàm PHP `preg_match_all()`, `preg_match()`, `preg_replace()`, và callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Quét tất cả thẻ `<form ...>` -> lấy thuộc tính `action` và `method` (mặc định `GET`); bỏ qua biểu thức template `{{...}}` và gỡ phần mã PHP động `<?php ... ?>` nếu có trong chuỗi action.
     * - Bước 2: Quét tất cả thẻ `<script|link|iframe|img|source|a>` có thuộc tính `src` hoặc `href`, lọc bỏ template `{{...}}` và mã PHP nhúng rồi đẩy qua `$push`.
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
     * Chức năng: Tìm các khối mã `<script>...</script>` và `<style>...</style>` viết trực tiếp bên trong file HTML/PHP rồi gọi đệ quy `extract()` để phân tích như mã JS/CSS thực thụ.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (nội dung HTML/PHP), $lineOffset (độ lệch dòng hiện tại), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; các tham chiếu tìm thấy trong khối nhúng được đẩy về `$push` với số dòng chuẩn theo file gốc.
     * Gọi đến đâu: PathUtils::lineAt(), $this->extract() (đệ quy), callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Duyệt lần lượt 2 cặp mẫu regex: `<script>` (phân tích như `'js'`) và `<style>` (phân tích như `'css'`).
     * - Bước 2: Với mỗi khối tìm được, xác định vị trí dấu `>` đóng thẻ mở để tính số dòng bắt đầu (`$startLine`).
     * - Bước 3: Gọi đệ quy `$this->extract($blockContent, $blockLang, $startLine)` rồi đẩy từng kết quả nhận được về `$push` (đánh dấu `$isLine = true` vì số dòng đã được tính sẵn).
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
     * Chức năng: Trích xuất các liên kết trong mã nguồn CSS/SCSS/SASS/LESS gồm lệnh `@import`/`@use`/`@forward` và đường dẫn tài nguyên `url(...)` (ảnh nền, font chữ...).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (nội dung CSS đã bỏ comment), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy từng liên kết với loại `'path'` và kiểu cạnh `'css-import'` hoặc `'css-asset'`.
     * Gọi đến đâu: Hàm PHP `preg_match_all()` và callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Quét `@import`, `@use`, `@forward` (hỗ trợ cả dạng `@import url('...')` và `@import '...'`).
     * - Bước 2: Quét các biểu thức `url(...)` để bắt liên kết tới file hình ảnh hoặc font.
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
     * Chức năng: Kiểm tra xem một chuỗi tham chiếu có thuộc các giao thức/liên kết không cần phân tích phụ thuộc hay không (ví dụ neo `#top`, `mailto:`, `tel:`, `data:`, `javascript:`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $ref (chuỗi đường dẫn thô).
     * - Đầu ra: `true` nếu cần bỏ qua; `false` nếu hợp lệ để phân tích tiếp.
     * Gọi đến đâu: Hàm PHP `trim()`, `str_starts_with()`, `preg_match()`.
     * Cách hoạt động:
     * - Bước 1: Cắt khoảng trắng hai đầu; trả về `true` nếu rỗng, bắt đầu bằng `#`, hoặc bắt đầu bằng một trong 4 giao thức `mailto:`, `tel:`, `data:`, `javascript:`.
     */
    private static function isIgnoredScheme(string $ref): bool
    {
        $r = trim($ref);
        return $r === '' || str_starts_with($r, '#') || preg_match('/^(?:mailto|tel|data|javascript):/i', $r) === 1;
    }

    /**
     * Chức năng: Làm sạch chuỗi đường dẫn API endpoint (bỏ query string `?a=1`, bỏ phần biến động JS `${id}`, bỏ thẻ PHP nhúng `<?php ... ?>`, gom nhiều dấu `/` liền nhau và bỏ dấu `/` dư ở cuối).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $raw (chuỗi endpoint thô lấy từ code).
     * - Đầu ra: Chuỗi endpoint sạch gọn dùng để so khớp route và chuẩn hóa hiển thị.
     * Gọi đến đâu: PathUtils::cleanRef(), hàm PHP `preg_replace()`, `trim()`.
     * Cách hoạt động:
     * - Bước 1: Bỏ phần `?query` và `#hash` bằng `PathUtils::cleanRef()`.
     * - Bước 2: Xóa các đoạn nội suy biến JS `${...}` và mã PHP `<?...?>`.
     * - Bước 3: Thay nhiều dấu `/` liên tiếp thành 1 dấu `/`, bỏ dấu `/` ở cuối chuỗi rồi cắt khoảng trắng thừa.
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
