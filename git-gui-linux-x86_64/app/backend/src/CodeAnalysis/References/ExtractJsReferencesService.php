<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "thám tử soi code JavaScript / TypeScript".
 * Nhiệm vụ của nó là đọc văn bản mã nguồn JS/TS (đã xóa comment) để tìm mọi
 * liên kết mà file JS đó gọi đi nơi khác, bao gồm:
 *   - Nhập/xuất module (`import`, `export ... from`, `require`, `new Worker`).
 *   - Gọi API bằng `fetch(...)` hoặc các hàm bọc tự viết kiểu `api('/api/...')`.
 *   - Gọi mạng qua thư viện phổ biến (`axios`, jQuery `$.get`/`$.post`/`$.ajax`,
 *     `XMLHttpRequest.open`, `WebSocket`, `EventSource`).
 *   - Chuyển trang trình duyệt (`location.href = ...`, `location.replace(...)`, `.load(...)`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `ExtractReferencesService::extract()` khi gặp file JS/TS hoặc
 *   đoạn `<script>...</script>` nhúng trong HTML/PHP.
 * - Gọi tới:
 *   + Hàm callback `$push` do `ExtractReferencesService` truyền vào để ghi nhận từng liên kết tìm thấy.
 *   + `PathUtils::isExternalUrl()` và `PathUtils::cleanRef()` để phân biệt URL ngoài với file nội bộ.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Quét các lệnh nạp file/module (`extractImports`).
 * Bước 2: Quét `fetch()` và hàm bọc gọi `/api/...`, tự đoán phương thức GET/POST/PUT/DELETE (`extractFetchAndWrappers`).
 * Bước 3: Quét thư viện gọi HTTP/Realtime như axios, jQuery, XHR, WebSocket, SSE (`extractClientLibraries`).
 * Bước 4: Quét các câu lệnh chuyển trang hoặc tải trang con (`extractNavigation`).
 * ============================================================================
 */

namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;

// Extracts JS/TS module imports, fetch/API calls, WebSocket/SSE/Worker, and navigation references.
final class ExtractJsReferencesService
{
    /** @var array<string, true> */
    private const SKIP_WRAPPER_FNS = [
        'fetch' => true, 'Error' => true, 'setStatus' => true,
        'console' => true, 'log' => true, 'warn' => true, 'error' => true,
    ];

    /**
     * Chức năng: Điểm vào chính để trích xuất toàn bộ các tham chiếu có trong một đoạn mã JavaScript/TypeScript.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $text: Mã nguồn JS/TS đã được bỏ chú thích (comment).
     *   + $push: Hàm callback nhận từng liên kết tìm được (đường dẫn, loại, kiểu cạnh, vị trí byte, thông tin phụ).
     * - Đầu ra: Không trả về giá trị; kết quả được đẩy trực tiếp qua hàm `$push`.
     * Gọi đến đâu: $this->extractImports(), $this->extractFetchAndWrappers(), $this->extractClientLibraries(), $this->extractNavigation().
     * Cách hoạt động:
     * - Bước 1: Lần lượt gọi 4 hàm con chuyên biệt để quét đủ 4 nhóm liên kết trong JS.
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
     * Chức năng: Tìm các câu lệnh nạp file/module JS khác (`import`, `export ... from`, `import()`, `require()`, `new Worker()`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (mã JS), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy từng đường dẫn tìm được với loại `'path'` và kiểu cạnh `'js-import'`.
     * Gọi đến đâu: Hàm PHP `preg_match_all()` và callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Quét cú pháp ES Module tĩnh (`import ... from '...'` hoặc `export ... from '...'`).
     * - Bước 2: Quét cú pháp nạp động (`import('...')` và CommonJS `require('...')`).
     * - Bước 3: Quét khởi tạo luồng nền `new Worker('...')`.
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
     * Chức năng: Tìm các lời gọi API bằng hàm chuẩn `fetch(...)` hoặc bằng các hàm bọc tự viết gọi đường dẫn bắt đầu bằng `/api/...` (ví dụ `api('/api/status', body)`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (mã JS), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy từng lời gọi API với loại `'api'`, kiểu cạnh `'api-call'`, kèm phương thức HTTP (`GET`, `POST`...) và URL đích.
     * Gọi đến đâu: self::extractBalancedCall(), $this->inferWrapperMethod(), callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Tìm mọi `fetch('url', ...)` -> cắt đúng cặp ngoặc `(...)` của lời gọi đó -> tìm thuộc tính `method: '...'` bên trong (mặc định là `GET`).
     * - Bước 2: Tìm mọi lời gọi `tenHam('/api/...')` -> bỏ qua các hàm không phải gọi API trong danh sách `SKIP_WRAPPER_FNS` (như `console.log`, `Error`, `fetch`).
     * - Bước 3: Cắt cặp ngoặc của hàm bọc và gọi `inferWrapperMethod()` để suy đoán phương thức HTTP rồi đẩy kết quả qua `$push`.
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
     * Chức năng: Tìm các lời gọi mạng qua những thư viện/API trình duyệt phổ biến: Axios, jQuery AJAX, XMLHttpRequest, WebSocket và Server-Sent Events (EventSource).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (mã JS), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy từng endpoint kèm giao thức/phương thức (`GET`, `POST`, `WS`, `SSE`...) qua `$push`.
     * Gọi đến đâu: Hàm PHP `preg_match_all()`, `preg_match()`, và callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Quét `axios.get/post/put/patch/delete/head('url')`.
     * - Bước 2: Quét jQuery rút gọn `$.get`, `$.post`, `$.getJSON`.
     * - Bước 3: Quét cấu hình object `ajax({ url: ..., method/type: ... })` hoặc `axios({ ... })` (giới hạn 420 ký tự trong khối cấu hình).
     * - Bước 4: Quét `xhr.open('METHOD', 'url')`, `new WebSocket('url')` (gắn nhãn `WS`) và `new EventSource('url')` (gắn nhãn `SSE`).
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
     * Chức năng: Tìm các lệnh chuyển hướng trang hoặc nạp tệp trực tiếp từ trình duyệt (`.load(...)`, `location.href = ...`, `location.replace(...)`, `location.assign(...)`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (mã JS), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy liên kết chuyển hướng với phương thức `'NAV'` qua `$push`.
     * Gọi đến đâu: PathUtils::isExternalUrl(), PathUtils::cleanRef(), callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Duyệt qua 3 mẫu regex bắt câu lệnh chuyển trang / load nội dung (bỏ qua chuỗi template có `${...}`).
     * - Bước 2: Nếu đích đến là URL bên ngoài (`http://`, `https://`), ghi nhận là loại `'api'` (`php-redirect`).
     * - Bước 3: Nếu đích đến có đuôi file web quen thuộc (`.php`, `.json`, `.html`, `.htm`, `.js`, `.css`), ghi nhận là loại `'path'` (`js-fetch`) để nối trực tiếp vào nút file trong dự án.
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
     * Chức năng: Suy đoán phương thức HTTP (GET/POST/PUT/DELETE/PATCH) của một hàm bọc gọi API tự viết dựa trên tham số truyền vào và tên hàm.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $fnName (tên hàm bọc, ví dụ `apiPost` hoặc `api`), $callSlice (chuỗi tham số nằm trong cặp ngoặc `(...)`).
     * - Đầu ra: Chuỗi tên phương thức HTTP viết hoa (`GET`, `POST`, `PUT`, `DELETE`, `PATCH`).
     * Gọi đến đâu: Hàm PHP `preg_match()`, `strtolower()`, `str_contains()`.
     * Cách hoạt động:
     * - Bước 1: Nếu bên trong cặp ngoặc có ghi rõ `method: '...'`, lấy luôn phương thức đó.
     * - Bước 2: Nếu không, kiểm tra tên hàm có chứa chữ `post`, `put`, `delete`/`del`, `patch` hay không.
     * - Bước 3: Nếu vẫn chưa rõ, duyệt từng ký tự trong `$callSlice` (đếm độ sâu ngoặc `()`, `[]`, `{}`) để xem có dấu phẩy `,` ở cấp ngoài cùng hay không (tức là có tham số thứ 2 gửi dữ liệu body).
     * - Bước 4: Nếu có tham số thứ 2 và tên hàm không chứa chữ `get` thì suy ra là `POST`, ngược lại là `GET`.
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
     * Chức năng: Cắt lấy đúng đoạn văn bản từ dấu mở ngoặc `(` đến dấu đóng ngoặc `)` tương ứng của một lời gọi hàm (kể cả khi bên trong có ngoặc lồng nhau).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (toàn bộ mã nguồn), $startIdx (vị trí bắt đầu tên hàm), $maxLen (độ dài tối đa được phép quét, mặc định 320 ký tự).
     * - Đầu ra: Chuỗi bắt đầu bằng `(` và kết thúc bằng `)` tương ứng (hoặc cắt tại giới hạn `$maxLen`, hoặc rỗng nếu không thấy `(`).
     * Gọi đến đâu: Hàm PHP `strpos()`, `min()`, `strlen()`, `substr()`.
     * Cách hoạt động:
     * - Bước 1: Tìm vị trí dấu `(` đầu tiên kể từ `$startIdx`; nếu không có thì trả về chuỗi rỗng.
     * - Bước 2: Duyệt từng ký tự tối đa `$maxLen` byte: gặp `(` thì tăng biến đếm `$depth`, gặp `)` thì giảm `$depth`.
     * - Bước 3: Ngay khi `$depth` trở về 0 nghĩa là đã gặp đúng dấu ngoặc đóng khớp với ngoặc mở ban đầu -> cắt và trả về chuỗi.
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
