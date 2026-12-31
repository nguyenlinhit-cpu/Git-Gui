<?php
/**
 * Làm gì: Tìm các tệp và địa chỉ được mã JavaScript gọi đến.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;


final class ExtractJsReferencesService
{
    /** @var array<string, true> */
    private const SKIP_WRAPPER_FNS = [
        'fetch' => true, 'Error' => true, 'setStatus' => true,
        'console' => true, 'log' => true, 'warn' => true, 'error' => true,
    ];

    /**
     * Làm gì: Điểm vào chính để trích xuất toàn bộ các tham chiếu có trong một đoạn mã JavaScript/TypeScript.
     * Cách làm:
     * 1. Lần lượt gọi 4 hàm con chuyên biệt để quét đủ 4 nhóm liên kết trong JS.
     *
     * @param callable(string, string, string, int, bool=, array<string, mixed>=): void $push
     */
    public function extract(string $text, callable $push): void
    {
        $this->extractImports($text, $push);
        $this->extractFetchAndWrappers($text, $push);
        $this->extractClientLibraries($text, $push);
        $this->extractNavigation($text, $push);
    }

    /**
     * Làm gì: Tìm các câu lệnh nạp tệp/module JS khác (import, export... from,,, new ).
     * Cách làm:
     * 1. Quét cú pháp ES Module tĩnh (import... from '...' hoặc export... from '...').
     * 2. Quét cú pháp nạp động ( và CommonJS ).
     * 3. Quét chuẩn bị luồng nền new.
     */
    private function extractImports(string $text, callable $push): void
    {
        // Quét import/export tĩnh dạng: import x from './file.js' hoặc import './side-effect.js'
        if (preg_match_all('/\b(?:import|export)\s+(?:.*?\s+from\s+)?[\'"]([^\'"]+)[\'"]/s', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'js-import', $m[0][1]);
            }
        }
        // Quét nạp module động import('...') hoặc require('...')
        if (preg_match_all('/\b(?:import|require)\s*\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'js-import', $m[0][1]);
            }
        }
        // Quét Web Worker chạy file JS riêng biệt trên luồng nền
        if (preg_match_all('/\bnew\s+Worker\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'js-import', $m[0][1]);
            }
        }
    }

    /**
     * Làm gì: Tìm các lời gọi API bằng hàm chuẩn hoặc bằng các hàm bọc tự viết gọi đường dẫn bắt đầu bằng /api/... (ví dụ ).
     * Cách làm:
     * 1. Tìm mọi -> cắt đúng cặp ngoặc (...) của lời gọi đó -> tìm thông tin được giữ method: '...' bên trong (mặc định là GET).
     * 2. Tìm mọi lời gọi -> bỏ qua các hàm không phải gọi API trong danh sách SKIP_WRAPPER_FNS (như console.log, Error, fetch).
     * 3. Cắt cặp ngoặc của hàm bọc và gọi để suy đoán phương thức HTTP rồi đẩy kết quả qua push.
     */
    private function extractFetchAndWrappers(string $text, callable $push): void
    {
        // fetch(url, { method }) using balanced call paren slicing
        if (preg_match_all('/\bfetch\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $ep = trim($m[1][0]);
                // Lấy đúng đoạn tham số trong dấu (...) của riêng lệnh fetch này để không đọc nhầm method của lệnh fetch khác phía sau
                $callSlice = self::extractBalancedCall($text, $m[0][1]);
                $method = preg_match('/\bmethod\s*:\s*[\'"`]([A-Za-z]+)[\'"`]/i', $callSlice, $methM)
                    ? strtoupper($methM[1])
                    : 'GET';
                $push($ep, 'api', 'api-call', $m[0][1], false, ['method' => $method, 'endpoint' => $ep]);
            }
        }

        // Custom API wrapper calls: api('/api/...', body)
        if (preg_match_all('/\b([A-Za-z_$][A-Za-z0-9_$]*)\s*\(\s*[\'"`](\/api\/[^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $fnName = $m[1][0];
                // Bỏ qua các hàm quen thuộc như fetch (đã xử lý ở trên) hay console.log/Error chỉ in chuỗi '/api/...'
                if (isset(self::SKIP_WRAPPER_FNS[$fnName])) {
                    continue;
                }
                $ep = trim($m[2][0]);
                $callSlice = self::extractBalancedCall($text, $m[0][1], 260);
                $method = $this->inferWrapperMethod($fnName, $callSlice);
                $push($ep, 'api', 'api-call', $m[0][1], false, ['method' => $method, 'endpoint' => $ep]);
            }
        }
    }

    /**
     * Làm gì: Tìm các kết nối mạng được mã JavaScript tạo ra.
     * Cách làm:
     * 1. Nhận biết những cách gọi mạng và thư viện thông dụng trong mã.
     * 2. Đọc địa chỉ cùng cách gửi yêu cầu nếu xác định được.
     * 3. Ghi loại kết nối và vị trí dòng để dựng liên kết.
     */
    private function extractClientLibraries(string $text, callable $push): void
    {
        // Quét axios.get/post/put/patch/delete/head(...)
        if (preg_match_all('/\baxios\.(get|post|put|patch|delete|head)\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[2][0], 'api', 'api-call', $m[0][1], false, ['method' => strtoupper($m[1][0]), 'endpoint' => $m[2][0]]);
            }
        }
        // Quét jQuery $.get / $.post / $.getJSON
        if (preg_match_all('/\$\.(get|post|getJSON)\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $method = strtolower($m[1][0]) === 'post' ? 'POST' : 'GET';
                $push($m[2][0], 'api', 'api-call', $m[0][1], false, ['method' => $method, 'endpoint' => $m[2][0]]);
            }
        }
        // Quét cấu hình dạng đối tượng $.ajax({ url: ..., type: ... }) hoặc axios({ url: ..., method: ... })
        if (preg_match_all('/\b(?:ajax|axios)\s*\(\s*\{(.{0,420}?)\}/is', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                if (!preg_match('/\burl\s*:\s*[\'"`]([^\'"`\n]+)[\'"`]/i', $m[1][0], $urlM, PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                $method = preg_match('/\b(?:method|type)\s*:\s*[\'"`]([A-Za-z]+)[\'"`]/i', $m[1][0], $mM)
                    ? strtoupper($mM[1])
                    : 'GET';
                // Cộng offset của khối {...} với offset của url bên trong để tính chính xác số dòng
                $push($urlM[1][0], 'api', 'api-call', $m[1][1] + $urlM[0][1], false, ['method' => $method, 'endpoint' => $urlM[1][0]]);
            }
        }
        // Quét XMLHttpRequest cổ điển: xhr.open('POST', '/api/...')
        if (preg_match_all('/\.open\s*\(\s*[\'"]([A-Z]+)[\'"]\s*,\s*[\'"`]([^\'"`\n]+)[\'"`]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[2][0], 'api', 'api-call', $m[0][1], false, ['method' => strtoupper($m[1][0]), 'endpoint' => $m[2][0]]);
            }
        }
        // Quét kết nối thời gian thực WebSocket (gắn phương thức WS)
        if (preg_match_all('/\bnew\s+WebSocket\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'api', 'api-call', $m[0][1], false, ['method' => 'WS', 'endpoint' => $m[1][0]]);
            }
        }
        // Quét luồng sự kiện một chiều Server-Sent Events (gắn phương thức SSE)
        if (preg_match_all('/\bnew\s+EventSource\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'api', 'api-call', $m[0][1], false, ['method' => 'SSE', 'endpoint' => $m[1][0]]);
            }
        }
    }

    /**
     * Làm gì: Tìm các địa chỉ mà mã JavaScript dùng để mở hoặc chuyển trang.
     * Cách làm:
     * 1. Nhận biết những lệnh mở trang và gán địa chỉ mới.
     * 2. Lấy địa chỉ cùng vị trí dòng để bổ sung vào danh sách liên kết.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     */
    private function extractNavigation(string $text, callable $push): void
    {
        $patterns = [
            '/\.(?:load)\s*\(\s*[\'"`]([^\'"`${}\n]+)[\'"`]/',
            '/\blocation(?:\.href)?\s*=\s*[\'"`]([^\'"`${}\n]+)[\'"`]/',
            '/\blocation\.(?:replace|assign)\s*\(\s*[\'"`]([^\'"`${}\n]+)[\'"`]/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($matches as $m) {
                    if (PathUtils::isExternalUrl($m[1][0])) {
                        $push($m[1][0], 'api', 'php-redirect', $m[0][1], false, ['method' => 'NAV', 'endpoint' => $m[1][0]]);
                    } elseif (preg_match('/\.(?:php|json|html|htm|js|css)$/i', PathUtils::cleanRef($m[1][0])) === 1) {
                        $push($m[1][0], 'path', 'js-fetch', $m[0][1], false, ['method' => 'NAV', 'endpoint' => $m[1][0]]);
                    }
                }
            }
        }
    }

    /**
     * Làm gì: Nhận biết cách gửi dữ liệu của hàm gọi mạng được viết riêng.
     * Cách làm:
     * 1. Xem tên hàm và thông tin được truyền vào.
     * 2. Ưu tiên cách gửi được ghi rõ, nếu không thì dùng dấu hiệu có nội dung gửi kèm.
     */
    private function inferWrapperMethod(string $fnName, string $callSlice): string
    {
        // Ưu tiên 1: Có ghi rõ thuộc tính method trong tham số gọi hàm
        if (preg_match('/\bmethod\s*:\s*[\'"`]([A-Za-z]+)[\'"`]/i', $callSlice, $methM)) {
            return strtoupper($methM[1]);
        }
        // Ưu tiên 2: Đoán theo tên hàm bọc (ví dụ postJson, deleteBranch...)
        $lowerFn = strtolower($fnName);
        if (str_contains($lowerFn, 'post')) {
            return 'POST';
        }
        if (str_contains($lowerFn, 'put')) {
            return 'PUT';
        }
        if (str_contains($lowerFn, 'delete') || str_contains($lowerFn, 'del')) {
            return 'DELETE';
        }
        if (str_contains($lowerFn, 'patch')) {
            return 'PATCH';
        }

        // Ưu tiên 3: Kiểm tra xem hàm có nhận tham số thứ 2 (thường là payload gửi lên server) hay không
        $depth = 0;
        $hasSecondArg = false;
        $sliceLen = strlen($callSlice);
        for ($i = 1; $i < $sliceLen - 1; $i++) {
            $c = $callSlice[$i];
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                // Chỉ tính dấu phẩy nằm ngoài mọi ngoặc lồng nhau
                $hasSecondArg = true;
                break;
            }
        }

        return ($hasSecondArg && !str_contains($lowerFn, 'get')) ? 'POST' : 'GET';
    }

    /**
     * Làm gì: Lấy đúng phần nội dung nằm trong một cặp ngoặc của lời.
     * Cách làm:
     * 1. Bắt đầu tại dấu mở ngoặc và đếm các cấp ngoặc lồng nhau.
     * 2. Bỏ qua ngoặc nằm trong chuỗi chữ hoặc chú thích.
     * 3. Dừng khi đóng đúng cặp ngoặc ban đầu.
     */
    private static function extractBalancedCall(string $text, int $startIdx, int $maxLen = 320): string
    {
        $openIdx = strpos($text, '(', $startIdx);
        if ($openIdx === false) {
            return '';
        }
        $depth = 0;
        $end = min(strlen($text), $openIdx + $maxLen);
        for ($i = $openIdx; $i < $end; $i++) {
            if ($text[$i] === '(') {
                $depth++;
            } elseif ($text[$i] === ')') {
                $depth--;
                if ($depth === 0) {
                    return substr($text, $openIdx, $i - $openIdx + 1);
                }
            }
        }
        return substr($text, $openIdx, $end - $openIdx);
    }
}
