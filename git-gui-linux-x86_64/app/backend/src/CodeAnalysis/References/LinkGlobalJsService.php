<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "cầu nối hàm JavaScript toàn cục" cho các dự án web dùng thẻ
 * `<script src="...">` truyền thống (không dùng `import/export`).
 * Trong kiểu viết JS cổ điển, trang HTML nạp nhiều file JS cùng lúc (ví dụ
 * `utils.js` và `app.js`), rồi `app.js` gọi thẳng hàm `formatDate()` khai báo
 * trong `utils.js` mà không cần câu lệnh `import`. Bộ trích xuất thông thường
 * sẽ không thấy đường nối giữa hai file này; file này chuyên dò ra các lời gọi
 * ngầm đó (kể cả thư viện `hljs` của Highlight.js) để nối chúng lại trên đồ thị.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `AnalyzeCodebaseService::analyze()` ngay sau khi đã giải quyết
 *   xong các cạnh phụ thuộc code cơ bản (nhờ vậy đã biết trang HTML/PHP nào nạp
 *   những file JS nào).
 * - Gọi tới:
 *   + `PathUtils::stripComments()` và `PathUtils::lineAt()`: Gỡ comment và tính số dòng.
 *   + Callback `$addDepRef` (từ `GraphBuilder::addDepRef`): Thêm cạnh loại `'js-call'` vào đồ thị.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Gom nhóm các file JS được nạp chung bởi cùng một trang HTML/PHP (dựa trên cạnh `html-link`).
 * Bước 2: Với mỗi nhóm có từ 2 file JS trở lên, tìm tất cả các hàm toàn cục chỉ được khai báo duy nhất ở 1 file (`collectUniqueTopLevelSymbols`), bỏ qua tên hàm có sẵn của trình duyệt.
 * Bước 3: Xóa comment và che trắng các chuỗi ký tự trong từng file JS, sau đó quét xem file này có gọi hàm toàn cục của file kia (hoặc gọi `hljs.*` khi cùng nạp `highlight.js`) hay không.
 * Bước 4: Nối cạnh `'js-call'` từ file gọi sang file khai báo hàm kèm số dòng chính xác.
 * ============================================================================
 */

namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;

// Resolves classic <script> global JS function calls between scripts co-loaded by the same page.
final class LinkGlobalJsService
{
    /** @var array<string, true> */
    private const JS_BUILTINS = [
        'get' => true, 'set' => true, 'add' => true, 'has' => true, 'map' => true, 'for' => true,
        'log' => true, 'run' => true, 'pop' => true, 'min' => true, 'max' => true, 'abs' => true,
        'init' => true, 'open' => true, 'close' => true, 'load' => true, 'save' => true, 'send' => true,
        'find' => true, 'sort' => true, 'join' => true, 'push' => true, 'keys' => true,
        'alert' => true, 'confirm' => true, 'prompt' => true, 'print' => true, 'focus' => true,
        'blur' => true, 'click' => true, 'submit' => true, 'fetch' => true, 'parse' => true,
        'stringify' => true, 'eval' => true, 'Number' => true, 'String' => true, 'Boolean' => true,
        'Array' => true, 'Object' => true, 'Error' => true, 'Promise' => true, 'Date' => true,
        'Math' => true, 'JSON' => true, 'RegExp' => true, 'Map' => true, 'Set' => true,
        'URL' => true, 'FormData' => true, 'Worker' => true, 'setTimeout' => true, 'setInterval' => true,
        'clearTimeout' => true, 'clearInterval' => true, 'requestAnimationFrame' => true,
        'encodeURIComponent' => true, 'decodeURIComponent' => true, 'parseInt' => true,
        'parseFloat' => true, 'isNaN' => true, 'isFinite' => true,
    ];

    /**
     * Chức năng: Phân tích toàn bộ các nhóm file JS được tải chung trên một trang web và nối cạnh phụ thuộc khi một file gọi hàm toàn cục khai báo ở file khác.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $files: Danh sách file đã chuẩn hóa (có `path`, `content`).
     *   + $edges: Danh sách cạnh đã dựng trước đó (dùng để tìm cạnh `html-link` nối trang web tới file JS).
     *   + $nodeMap: Bản đồ các nút hiện có (dùng để kiểm tra đích đến có đúng là file JS không).
     *   + $addDepRef: Callback thêm cạnh phụ thuộc vào `GraphBuilder`.
     * - Đầu ra: Không trả về giá trị; các đường nối mới được đẩy qua `$addDepRef`.
     * Gọi đến đâu: $this->collectUniqueTopLevelSymbols(), PathUtils::stripComments(), PathUtils::lineAt(), callback `$addDepRef`.
     * Cách hoạt động:
     * - Bước 1: Lập bảng tra cứu nhanh `$fileContentById` theo ID `'file:...'`.
     * - Bước 2: Duyệt `$edges` tìm các cạnh `html-link` trỏ tới nút có ngôn ngữ `'js'`, gom các file JS có chung trang nguồn vào `$pagesWithScripts`.
     * - Bước 3: Với mỗi trang nạp >= 2 file JS:
     *   + Gọi `collectUniqueTopLevelSymbols()` lấy danh sách hàm toàn cục không bị trùng tên giữa các file.
     *   + Kiểm tra xem trong nhóm có file `highlight(.min).js` (cung cấp biến toàn cục `hljs`) hay không.
     *   + Ghép tất cả tên hàm thành một biểu thức regex duy nhất (đảm bảo trước tên hàm không có dấu `.` để không bắt nhầm `obj.tenHam()`).
     * - Bước 4: Với từng file JS (bỏ qua file nén `.min.js`), xóa comment và thay mọi chuỗi nháy đơn/kép bằng khoảng trắng (giữ nguyên số dòng), rồi quét lời gọi hàm toàn cục (bỏ qua dòng khai báo `function tenHam(`) và lời gọi `hljs.*`, đẩy kết quả qua `$addDepRef`.
     *
     * @param list<array{path: string, content: string, lang?: string}> $files
     * @param list<array<string, mixed>> $edges
     * @param array<string, array<string, mixed>> $nodeMap
     * @param callable(string, string, array<string, mixed>, bool=): void $addDepRef
     */
    public function link(array $files, array $edges, array $nodeMap, callable $addDepRef): void
    {
        $fileContentById = [];
        foreach ($files as $f) {
            $fileContentById['file:' . $f['path']] = $f;
        }

        // Gom nhóm các file JS được cùng một trang HTML/PHP nạp qua thẻ <script src="...">
        /** @var array<string, array<string, true>> $pagesWithScripts */
        $pagesWithScripts = [];
        foreach ($edges as $e) {
            if (($e['kind'] ?? '') !== 'dependency' || ($e['edgeType'] ?? '') !== 'html-link') {
                continue;
            }
            $targetId = (string) ($e['target'] ?? '');
            $tgt = $nodeMap[$targetId] ?? null;
            if ($tgt === null || ($tgt['lang'] ?? '') !== 'js') {
                continue;
            }
            $sourceId = (string) $e['source'];
            $pagesWithScripts[$sourceId][$targetId] = true;
        }

        foreach ($pagesWithScripts as $scriptSet) {
            // Cần ít nhất 2 file JS dùng chung trang mới có thể gọi chéo lẫn nhau
            if (count($scriptSet) < 2) {
                continue;
            }
            $group = array_keys($scriptSet);
            $uniqueSymbols = $this->collectUniqueTopLevelSymbols($group, $fileContentById);

            // Nhận diện thư viện Highlight.js nếu có trong nhóm script để bắt lời gọi biến toàn cục `hljs.*`
            $hljsProvider = null;
            foreach ($group as $id) {
                if (preg_match('/highlight(?:\.min)?\.js$/i', $id) === 1) {
                    $hljsProvider = $id;
                    break;
                }
            }

            if ($uniqueSymbols === [] && $hljsProvider === null) {
                continue;
            }

            // Tạo 1 biểu thức chính quy gom toàn bộ tên hàm toàn cục để quét nhanh chỉ trong 1 lượt
            $symPattern = null;
            if ($uniqueSymbols !== []) {
                $escaped = array_map(
                    static fn (string $s): string => preg_quote($s, '/'),
                    array_keys($uniqueSymbols),
                );
                // Lookbehind (?<![.\w$]) đảm bảo đây là lời gọi hàm độc lập, không phải phương thức obj.fn()
                $symPattern = '/(?<![.\w$])(' . implode('|', $escaped) . ')\s*\(/';
            }

            foreach ($group as $fid) {
                $f = $fileContentById[$fid] ?? null;
                if ($f === null || ($f['content'] ?? '') === '' || preg_match('/\.min\.js$/i', $f['path']) === 1) {
                    continue;
                }
                // Xóa comment và che trắng nội dung trong chuỗi ký tự để tránh bắt nhầm tên hàm nằm trong text hiển thị
                $cleaned = (string) preg_replace_callback(
                    '/\'(?:\\\\.|[^\'\\\\\n])*\'|"(?:\\\\.|[^"\\\\\n])*"/',
                    static fn (array $m): string => str_repeat(' ', strlen($m[0])),
                    PathUtils::stripComments($f['content'], 'js'),
                );

                if ($symPattern !== null && preg_match_all($symPattern, $cleaned, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                    foreach ($matches as $m) {
                        $sym = $m[1][0];
                        $ownerId = $uniqueSymbols[$sym] ?? null;
                        if ($ownerId === null || $ownerId === $fid) {
                            continue;
                        }
                        // Kiểm tra 16 ký tự ngay trước đó: nếu có từ khóa `function ` thì đây là định nghĩa hàm cục bộ, không phải lời gọi
                        $offset = $m[0][1];
                        $prefixStart = max(0, $offset - 16);
                        $prefix = substr($cleaned, $prefixStart, $offset - $prefixStart);
                        if (preg_match('/\bfunction\s*$/', $prefix) === 1) {
                            continue;
                        }
                        $addDepRef($fid, $ownerId, [
                            'line' => PathUtils::lineAt($cleaned, $offset),
                            'raw' => $sym,
                            'edgeType' => 'js-call',
                            'method' => null,
                            'endpoint' => "{$sym}()",
                        ]);
                    }
                }

                // Nếu file có gọi `hljs.` thì nối sang file highlight.js tương ứng
                if ($hljsProvider !== null && $hljsProvider !== $fid) {
                    if (preg_match_all('/(?<![.\w$])hljs\s*\./', $cleaned, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                        foreach ($matches as $m) {
                            $addDepRef($fid, $hljsProvider, [
                                'line' => PathUtils::lineAt($cleaned, $m[0][1]),
                                'raw' => 'hljs',
                                'edgeType' => 'js-call',
                                'method' => null,
                                'endpoint' => 'hljs.*',
                            ]);
                        }
                    }
                }
            }
        }
    }

    /**
     * Chức năng: Quét các khai báo hàm/biến cấp cao nhất (top-level, sát lề trái) trong một nhóm file JS và chỉ giữ lại những tên hàm có chủ sở hữu duy nhất (chỉ khai báo ở đúng 1 file) để đảm bảo nối đúng, không đoán mò khi trùng tên.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $group (danh sách ID file JS trong cùng một trang), $fileContentById (bản đồ tra cứu nội dung file).
     * - Đầu ra: Mảng ánh xạ `[tenHam => fileIdChuSoHuu]` chỉ gồm các hàm có duy nhất 1 file khai báo.
     * Gọi đến đâu: PathUtils::stripComments(), hàm PHP `preg_match_all()`, `array_key_first()`.
     * Cách hoạt động:
     * - Bước 1: Định nghĩa 3 mẫu khai báo top-level: `function foo(`, `const/let/var foo = (...) =>` hoặc `function`, và `window.foo =` / `globalThis.foo =`.
     * - Bước 2: Duyệt từng file JS (bỏ qua file `.min.js` hoặc file rỗng), bỏ comment rồi thu thập tất cả tên hàm dài >= 3 ký tự và không nằm trong danh sách tên quen thuộc `JS_BUILTINS`.
     * - Bước 3: Lọc bỏ các tên hàm xuất hiện ở từ 2 file trở lên (tránh mơ hồ), trả về mảng ánh xạ tên hàm -> file sở hữu duy nhất.
     *
     * @param list<string> $group
     * @param array<string, array{path: string, content: string, lang?: string}> $fileContentById
     * @return array<string, string>
     */
    private function collectUniqueTopLevelSymbols(array $group, array $fileContentById): array
    {
        /** @var array<string, array<string, true>> $declOwners */
        $declOwners = [];
        // Chỉ bắt khai báo nằm sát đầu dòng (^) để ưu tiên hàm toàn cục thay vì hàm con lồng sâu bên trong
        $declPatterns = [
            '/^(?:async\s+)?function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/m',
            '/^(?:const|let|var)\s+([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(?:async\s*)?(?:\([^)]*\)\s*=>|[A-Za-z_][A-Za-z0-9_]*\s*=>|function\b)/m',
            '/^(?:window|globalThis)\.([A-Za-z_][A-Za-z0-9_]*)\s*=/m',
        ];

        foreach ($group as $fid) {
            $f = $fileContentById[$fid] ?? null;
            if ($f === null || ($f['content'] ?? '') === '' || preg_match('/\.min\.js$/i', $f['path']) === 1) {
                continue;
            }
            $stripped = PathUtils::stripComments($f['content'], 'js');
            foreach ($declPatterns as $pattern) {
                if (preg_match_all($pattern, $stripped, $matches)) {
                    foreach ($matches[1] as $sym) {
                        // Bỏ qua tên quá ngắn (< 3 ký tự) hoặc trùng tên hàm/lớp chuẩn của JavaScript
                        if (strlen($sym) < 3 || isset(self::JS_BUILTINS[$sym])) {
                            continue;
                        }
                        $declOwners[$sym][$fid] = true;
                    }
                }
            }
        }

        // Chỉ giữ những hàm thuộc về duy nhất 1 file để tránh nối nhầm khi nhiều file cùng khai báo tên giống nhau
        $unique = [];
        foreach ($declOwners as $sym => $owners) {
            if (count($owners) === 1) {
                $unique[$sym] = (string) array_key_first($owners);
            }
        }
        return $unique;
    }
}
