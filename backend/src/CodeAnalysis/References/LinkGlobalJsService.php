<?php
/**
 * Làm gì: Nối lời gọi giữa những tệp JavaScript cùng được một trang nạp vào.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;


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
     * Làm gì: Nối lời gọi giữa các tệp JavaScript được cùng một trang sử dụng.
     * Cách làm:
     * 1. Tìm các trang và nhóm tệp được nạp cùng nhau.
     * 2. Ghi nhận tên hàm chỉ xuất hiện ở một tệp để tránh đoán nhầm.
     * 3. Tìm lời gọi ở tệp khác và ghi đường nối khi xác định được nơi khai báo.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Ghi nhận tên hàm hoặc biến chỉ thuộc về một tệp JavaScript.
     * Cách làm:
     * 1. Đọc các tên khai báo ở ngoài cùng của từng tệp.
     * 2. Nếu cùng tên xuất hiện ở nhiều tệp thì bỏ tên đó.
     * 3. Giữ những tên có một nơi khai báo rõ ràng để nối lời gọi chính xác.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
