<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "thám tử soi code PHP".
 * Nhiệm vụ của nó là đọc mã nguồn một file PHP (đã gỡ comment) để phát hiện
 * mọi đường liên kết đi ra từ file PHP đó, bao gồm:
 *   - Nhúng file PHP khác (`require`, `require_once`, `include`, `include_once`).
 *   - Chuyển hướng HTTP (`header('Location: ...')`).
 *   - Gọi HTTP/API ra bên ngoài hoặc sang dịch vụ khác (`curl_init`, `curl_setopt`,
 *     `file_get_contents('https://...')`, Guzzle/HTTP client `$client->get/post(...)`).
 *   - Sử dụng class/namespace khác (`use ...;`, `extends`, `implements`, `new ClassName`,
 *     `ClassName::method`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `ExtractReferencesService::extract()` khi gặp file có ngôn ngữ `'php'`.
 * - Gọi tới:
 *   + Hàm callback `$push` của `ExtractReferencesService` để lưu từng tham chiếu tìm thấy.
 *   + `PathUtils::isExternalUrl()` và `PathUtils::cleanRef()` để phân loại URL chuyển hướng.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Quét các lệnh nạp file `require`/`include` kể cả khi ghép với `__DIR__`, `dirname(__DIR__, N)`, `DOCUMENT_ROOT` (`extractIncludes`).
 * Bước 2: Quét các lệnh chuyển hướng `header('Location: ...')` (`extractRedirects`).
 * Bước 3: Quét các lệnh gọi API bằng cURL, `file_get_contents` và HTTP client (`extractOutboundHttp`).
 * Bước 4: Quét các tham chiếu class/namespace (`use`, `extends`, `implements`, `new`, gọi tĩnh `::`) (`extractSymbols`).
 * ============================================================================
 */

namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;

// Extracts PHP includes, redirects, outbound HTTP/cURL calls, and namespace/class references.
final class ExtractPhpReferencesService
{
    /**
     * Chức năng: Điểm vào chính để trích xuất toàn bộ các mối liên kết có trong một file PHP.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $text: Mã nguồn PHP đã được bỏ comment.
     *   + $push: Hàm callback ghi nhận từng liên kết phát hiện được.
     * - Đầu ra: Không trả về giá trị; toàn bộ tham chiếu được truyền qua `$push`.
     * Gọi đến đâu: $this->extractIncludes(), $this->extractRedirects(), $this->extractOutboundHttp(), $this->extractSymbols().
     * Cách hoạt động:
     * - Bước 1: Chạy tuần tự 4 hàm con để bắt đủ 4 nhóm liên kết PHP.
     *
     * @param callable(string, string, string, int, bool=, array<string, mixed>=): void $push
     */
    public function extract(string $text, callable $push): void
    {
        $this->extractIncludes($text, $push);
        $this->extractRedirects($text, $push);
        $this->extractOutboundHttp($text, $push);
        $this->extractSymbols($text, $push);
    }

    /**
     * Chức năng: Tìm các lệnh nhúng file (`require`, `require_once`, `include`, `include_once`) và tái dựng lại đường dẫn file tương đối/tuyệt đối.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (mã PHP), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy từng đường dẫn tìm được với loại `'path'` và kiểu cạnh `'php-include'`.
     * Gọi đến đâu: Hàm PHP `preg_match_all()`, `preg_match()`, `array_filter()`, `implode()`, và callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Bắt biểu thức phía sau từ khóa `require/include` đến hết câu lệnh.
     * - Bước 2: Gom tất cả các chuỗi nằm trong dấu nháy đơn/nháy kép của biểu thức đó (bỏ chuỗi `'DOCUMENT_ROOT'` trong `$_SERVER['DOCUMENT_ROOT']`).
     * - Bước 3: Nối các mảnh đường dẫn lại (dùng `/` nếu biểu thức có dùng hằng số `DIRECTORY_SEPARATOR`).
     * - Bước 4: Nếu có `dirname(__DIR__, N)`, thêm tương ứng N lần `../` vào đầu đường dẫn; nếu có `DOCUMENT_ROOT`, thêm `/` ở đầu để hiểu là tính từ thư mục gốc dự án.
     * - Bước 5: Đẩy đường dẫn đã ghép cho `$push`.
     */
    private function extractIncludes(string $text, callable $push): void
    {
        // Supports __DIR__, dirname(__DIR__[, N]), DOCUMENT_ROOT, DIRECTORY_SEPARATOR
        $pattern = '/\b(?:require|require_once|include|include_once)\b([^;\n]+)/i';
        if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        foreach ($matches as $m) {
            $expr = $m[1][0];
            // Trích mọi đoạn chuỗi nằm trong ngoặc đơn/kép của biểu thức require/include
            if (!preg_match_all('/[\'"]([^\'"]+)[\'"]/', $expr, $strMatches)) {
                continue;
            }
            // Loại bỏ khóa 'DOCUMENT_ROOT' vì đó là tên chỉ mục trong $_SERVER['DOCUMENT_ROOT'], không phải tên thư mục
            $parts = array_values(array_filter(
                $strMatches[1],
                static fn (string $p): bool => $p !== 'DOCUMENT_ROOT',
            ));
            if ($parts === []) {
                continue;
            }

            // Nếu code ghép đường dẫn bằng DIRECTORY_SEPARATOR thì nối các mảnh bằng dấu '/'
            $target = implode(str_contains($expr, 'DIRECTORY_SEPARATOR') ? '/' : '', $parts);
            if (preg_match('/dirname\s*\(\s*__DIR__(?:\s*,\s*(\d+))?\s*\)/i', $expr, $dirUp)) {
                // Tính số cấp thư mục lùi lên (ví dụ dirname(__DIR__, 2) -> '../../')
                $levels = max(1, isset($dirUp[1]) && $dirUp[1] !== '' ? (int) $dirUp[1] : 1);
                $target = str_repeat('../', $levels) . ltrim($target, '/');
            } elseif (preg_match('/DOCUMENT_ROOT/i', $expr) === 1) {
                $target = '/' . ltrim($target, '/');
            }
            $push($target, 'path', 'php-include', $m[0][1]);
        }
    }

    /**
     * Chức năng: Tìm các câu lệnh chuyển hướng trình duyệt trong PHP (`header('Location: ...')`, kể cả khi nối với biến hoặc hằng số BASE_URL).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (mã PHP), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy liên kết với kiểu cạnh `'php-redirect'` và phương thức `'REDIRECT'`.
     * Gọi đến đâu: PathUtils::isExternalUrl(), PathUtils::cleanRef(), callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Dùng regex bắt `header('Location: ...')` và phần chuỗi nối phía sau nếu có dạng `header('Location: ' . BASE_URL . '/login.php')`.
     * - Bước 2: Lấy phần đường dẫn thực tế; nếu là URL ngoài thì đẩy dạng `'api'`, còn nếu kết thúc bằng `.php/.html/.htm` hoặc bắt đầu bằng `/` thì đẩy dạng `'path'` để nối với file nội bộ.
     */
    private function extractRedirects(string $text, callable $push): void
    {
        $pattern = '/\bheader\s*\(\s*[\'"]\s*Location\s*:\s*([^\'"]*)[\'"](?:\s*\.\s*(?:[A-Z_][A-Z0-9_]*|\$[A-Za-z_][A-Za-z0-9_]*)\s*\.\s*[\'"]([^\'"]+)[\'"])?/i';
        if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        foreach ($matches as $m) {
            // Nếu có nối biến/hằng số ở giữa (nhóm 2) thì ưu tiên lấy phần đường dẫn sau cùng
            $rawLoc = trim(($m[2][0] ?? '') !== '' ? $m[2][0] : ($m[1][0] ?? ''));
            if ($rawLoc === '') {
                continue;
            }
            if (PathUtils::isExternalUrl($rawLoc)) {
                $push($rawLoc, 'api', 'php-redirect', $m[0][1], false, ['method' => 'REDIRECT', 'endpoint' => $rawLoc]);
            } elseif (preg_match('/\.(?:php|html|htm)$/i', PathUtils::cleanRef($rawLoc)) === 1 || str_starts_with($rawLoc, '/')) {
                $push($rawLoc, 'path', 'php-redirect', $m[0][1], false, ['method' => 'REDIRECT', 'endpoint' => $rawLoc]);
            }
        }
    }

    /**
     * Chức năng: Tìm các lời gọi HTTP/API phát ra từ server PHP thông qua cURL, `file_get_contents('http...')` hoặc HTTP client (như Guzzle `$http->get/post(...)`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (mã PHP), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy từng endpoint với loại `'api'`, kiểu cạnh `'api-call'` và phương thức HTTP tương ứng.
     * Gọi đến đâu: $this->detectCurlMethod(), hàm PHP `preg_match_all()`, callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Quét `curl_init('url')` và `curl_setopt($ch, CURLOPT_URL, 'url')`; gọi `detectCurlMethod()` để xác định cURL đang gửi GET/POST/PUT/DELETE.
     * - Bước 2: Quét `file_get_contents('http(s)://...')` và ghi nhận phương thức `GET`.
     * - Bước 3: Quét các lời gọi kiểu đối tượng `->get/post/put/patch/delete/request('url')` và xác định phương thức ưu tiên từ tham số đầu (nếu dùng `request('POST', url)`) hoặc từ tên hàm.
     */
    private function extractOutboundHttp(string $text, callable $push): void
    {
        // Quét cả hai cách truyền URL phổ biến của thư viện cURL trong PHP
        $curlPatterns = [
            '/\bcurl_init\s*\(\s*[\'"](https?:\/\/[^\'"]+|\/[^\'"]+)[\'"]\s*\)/i',
            '/\bcurl_setopt\s*\([^,]+,\s*CURLOPT_URL\s*,\s*[\'"](https?:\/\/[^\'"]+|\/[^\'"]+)[\'"]/i',
        ];
        foreach ($curlPatterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($matches as $m) {
                    $push($m[1][0], 'api', 'api-call', $m[0][1], false, [
                        'method' => 'CURL ' . $this->detectCurlMethod($text, $m[0][1]),
                        'endpoint' => $m[1][0],
                    ]);
                }
            }
        }

        // Quét file_get_contents dùng để tải dữ liệu từ địa chỉ web (không tính đọc file ổ cứng)
        if (preg_match_all('/\bfile_get_contents\s*\(\s*[\'"](https?:\/\/[^\'"]+)[\'"]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'api', 'api-call', $m[0][1], false, ['method' => 'GET', 'endpoint' => $m[1][0]]);
            }
        }
        // Quét các thư viện HTTP client như Guzzle/Symfony HttpClient: $client->post('https://...') hoặc $client->request('PUT', '/api/...')
        if (preg_match_all('/->\s*(get|post|put|patch|delete|request)\s*\(\s*(?:[\'"]([A-Z]+)[\'"]\s*,\s*)?[\'"](https?:\/\/[^\'"]+|\/api\/[^\'"]+)[\'"]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $method = ($m[2][0] ?? '') !== '' ? $m[2][0] : ($m[1][0] !== '' ? $m[1][0] : 'GET');
                $push($m[3][0], 'api', 'api-call', $m[0][1], false, ['method' => strtoupper($method), 'endpoint' => $m[3][0]]);
            }
        }
    }

    /**
     * Chức năng: Tìm các tham chiếu đến class, interface, trait hoặc namespace PHP khác trong mã nguồn (`use`, `extends`, `implements`, `new`, gọi tĩnh `ClassName::...`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (mã PHP), $push (hàm ghi nhận kết quả).
     * - Đầu ra: Không trả về giá trị; đẩy từng tên đầy đủ hoặc tên ngắn của class với loại `'symbol'` và kiểu cạnh `'php-use'` hoặc `'php-class'`.
     * Gọi đến đâu: Hàm PHP `preg_match_all()`, `explode()`, `preg_split()`, callback `$push`.
     * Cách hoạt động:
     * - Bước 1: Quét lệnh `use` dạng gom nhóm `use App\Models\{User, Order as Ord};` -> tách từng mục theo dấu phẩy, bỏ phần bí danh `as ...` và ghép namespace gốc + tên class.
     * - Bước 2: Quét lệnh `use` đơn lẻ `use App\Services\Foo;` (hỗ trợ cả `use function`, `use const`, `as Alias`).
     * - Bước 3: Quét từ khóa kế thừa/khởi tạo (`extends`, `implements`, `new`).
     * - Bước 4: Quét lời gọi phương thức/hằng số tĩnh bắt đầu bằng chữ hoa (`PathUtils::normalizePath`).
     */
    private function extractSymbols(string $text, callable $push): void
    {
        // Quét câu lệnh use gom nhóm nhiều class trong ngoặc nhọn: use App\Foo\{Bar, Baz as B};
        if (preg_match_all('/^[ \t]*use\s+([A-Za-z0-9_\\\\]+)\\\\\{([^}]+)\}\s*;/m', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $bracePos = strpos($m[0][0], '{');
                $baseIdx = $m[0][1] + ($bracePos === false ? 0 : $bracePos) + 1;
                $cursor = 0;
                foreach (explode(',', $m[2][0]) as $item) {
                    // Cắt bỏ bí danh "as ..." để lấy tên class thật
                    $clsParts = preg_split('/\s+as\s+/i', trim($item), 2);
                    $cls = trim($clsParts[0] ?? '');
                    if ($cls !== '') {
                        $push($m[1][0] . '\\' . $cls, 'symbol', 'php-use', $baseIdx + $cursor);
                    }
                    $cursor += strlen($item) + 1;
                }
            }
        }
        // Quét câu lệnh use đơn lẻ trên từng dòng
        if (preg_match_all('/^[ \t]*use\s+(?:function\s+|const\s+)?([A-Za-z0-9_\\\\]+)(?:\s+as\s+[A-Za-z0-9_]+)?\s*;/m', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'symbol', 'php-use', $m[0][1]);
            }
        }
        // Quét các tham chiếu tạo đối tượng hoặc kế thừa (extends, implements, new)
        if (preg_match_all('/\b(?:extends|implements|new)\s+\\\\?([A-Za-z_][A-Za-z0-9_\\\\]*)/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'symbol', 'php-class', $m[0][1]);
            }
        }
        // Quét các lời gọi tĩnh dạng ClassName::method hoặc ClassName::CONST
        if (preg_match_all('/\b([A-Z][A-Za-z0-9_]+)::[A-Za-z_]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'symbol', 'php-class', $m[0][1]);
            }
        }
    }

    /**
     * Chức năng: Đoán phương thức HTTP (GET, POST, PUT, DELETE...) cho một lời gọi cURL bằng cách nhìn quanh vùng code lân cận.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (toàn bộ mã PHP), $idx (vị trí byte nơi phát hiện `curl_init` hoặc `CURLOPT_URL`).
     * - Đầu ra: Chuỗi phương thức HTTP viết hoa (`POST`, `PUT`, `DELETE`... hoặc mặc định `'GET'`).
     * Gọi đến đâu: Hàm PHP `max()`, `substr()`, `preg_match()`, `strtoupper()`.
     * Cách hoạt động:
     * - Bước 1: Cắt một cửa sổ mã nguồn xung quanh lời gọi cURL (lùi lại 120 byte và tiến tới 320 byte).
     * - Bước 2: Nếu thấy tùy chọn `CURLOPT_CUSTOMREQUEST` thì trả về đúng phương thức ghi trong đó.
     * - Bước 3: Nếu thấy `CURLOPT_POST` bật true/1 hoặc có `CURLOPT_POSTFIELDS` thì trả về `'POST'`; ngược lại trả về `'GET'`.
     */
    private function detectCurlMethod(string $text, int $idx): string
    {
        $start = max(0, $idx - 120);
        $slice = substr($text, $start, ($idx + 320) - $start);
        if (preg_match('/CURLOPT_CUSTOMREQUEST\s*,\s*[\'"]([A-Z]+)[\'"]/i', $slice, $custom)) {
            return strtoupper($custom[1]);
        }
        if (preg_match('/CURLOPT_POST\s*,\s*(?:true|1)/i', $slice) === 1 || preg_match('/CURLOPT_POSTFIELDS/i', $slice) === 1) {
            return 'POST';
        }
        return 'GET';
    }
}
