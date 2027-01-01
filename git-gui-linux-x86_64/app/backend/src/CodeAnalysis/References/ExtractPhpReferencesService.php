<?php
/**
 * Làm gì: Tìm các tệp, tên phần xử lý và địa chỉ được mã PHP gọi đến.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;


final class ExtractPhpReferencesService
{
    /**
     * Làm gì: Điểm vào chính để trích xuất toàn bộ các mối liên kết có trong một tệp PHP.
     * Cách làm:
     * 1. Chạy tuần tự 4 hàm con để bắt đủ 4 nhóm liên kết PHP.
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
     * Làm gì: Tìm các lệnh nhúng tệp (require, require_once, include, include_once) và tái dựng lại đường dẫn tệp tương đối/tuyệt đối.
     * Cách làm:
     * 1. Bắt biểu thức phía sau từ khóa require/include đến hết câu lệnh.
     * 2. Gom tất cả các chuỗi nằm trong dấu nháy đơn/nháy kép của biểu thức đó (bỏ chuỗi 'DOCUMENT_ROOT' trong _SERVER['DOCUMENT_ROOT']).
     * 3. Nối các mảnh đường dẫn lại (dùng / nếu biểu thức có dùng hằng số DIRECTORY_SEPARATOR).
     * 4. Đẩy đường dẫn đã ghép cho push.
     */
    private function extractIncludes(string $text, callable $push): void
    {
        // Nhận cả các cách ghép đường dẫn theo thư mục hiện tại hoặc thư mục gốc của trang.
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
     * Làm gì: Tìm địa chỉ chuyển trang do mã PHP yêu cầu.
     * Cách làm:
     * 1. Nhận biết thông tin chuyển trang trong các lệnh gửi kết quả.
     * 2. Tách địa chỉ và ghi vị trí dòng để dựng liên kết.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Tìm các địa chỉ được phần PHP gọi qua mạng.
     * Cách làm:
     * 1. Nhận biết cách mở địa chỉ hoặc dùng thư viện kết nối mạng.
     * 2. Đọc địa chỉ và cách gửi dữ liệu nếu mã nguồn ghi rõ.
     * 3. Gom vị trí dòng và loại lời gọi để phần dựng sơ đồ dùng tiếp.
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
     * Làm gì: Tìm những phần xử lý PHP được một tệp dùng đến.
     * Cách làm:
     * 1. Đọc các tên được nhập vào, kế thừa, tạo mới hoặc gọi trực tiếp.
     * 2. Bỏ tên không phù hợp rồi ghi tên đầy đủ và vị trí dòng.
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
     * Làm gì: Nhận biết cách gửi dữ liệu quanh một lời gọi thông tin cần.
     * Cách làm:
     * 1. Xem đoạn mã gần vị trí gọi mạng.
     * 2. Tìm lựa chọn gửi được ghi rõ hoặc dấu hiệu đang gửi nội dung.
     * 3. Dùng cách đọc thông thường nếu không có chỉ dẫn khác.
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
