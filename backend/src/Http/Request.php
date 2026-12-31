<?php

declare(strict_types=1);

namespace App\Http;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Http/Request.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Đóng gói toàn bộ thông tin của một yêu cầu HTTP từ trình duyệt thành một "phiếu yêu cầu"
 *   gọn gàng, an toàn và dễ đọc (`Request`).
 *   Một yêu cầu HTTP gồm:
 *     - `method`: Cách gọi (`GET` = chỉ đọc/xem dữ liệu, `POST` = gửi lệnh thay đổi).
 *     - `path`: Đường dẫn địa chỉ (ví dụ: `/api/status`).
 *     - `header`: Các dòng thông tin đính kèm (`Host`, `Origin`, `Content-Type`, ...).
 *     - `query`: Tham số gắn trên URL (ví dụ: `/api/log?limit=20` -> `limit = 20`).
 *     - `body`: Dữ liệu JSON gửi kèm trong yêu cầu `POST`.
 *   Ngoài việc đọc dữ liệu, class này còn KIỂM TRA CHẶT kiểu dữ liệu ngay tại cửa vào
 *   (chuỗi, số nguyên, đúng/sai, danh sách chuỗi, dung lượng tối đa) để nếu giao diện gửi sai
 *   thì báo lỗi ngay lập tức.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được tạo bởi: `backend/router.php` (qua `Request::fromGlobals()`), và các bài test tự động
 *     (truyền trực tiếp mảng giả lập vào `__construct()`).
 *   - Được sử dụng bởi: `RequestGuard` (đọc method/header) và `ApiController` (đọc mọi tham số API).
 *   - Gọi tới: `HttpException` (ném mã 400, 405, 413 khi dữ liệu/method không hợp lệ) và các hàm
 *     chuẩn PHP (`file_get_contents`, `parse_url`, `filter_var`, `json_decode`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. `fromGlobals()` chụp lại `$_SERVER`, `$_GET` và đọc luồng `php://input` (giới hạn dung lượng
 *      tối đa `$maxBody + 1` byte để phát hiện vượt ngưỡng mà không tốn bộ nhớ).
 *   2. Các hàm đọc thông tin chung (`path`, `method`, `header`, `requireMethod`) giúp xác thực tuyến gọi.
 *   3. Các hàm đọc query (`query`, `queryIntOrNull`, `queryInt`) và đọc JSON body (`json`,
 *      `bodyString`, `bodyBool`, `bodyStringList`, `cwd`) tự động giải mã, lưu đệm (cache) phần JSON
 *      và kiểm tra kiểu dữ liệu nghiêm ngặt.
 * ============================================================================
 */
final class Request
{
    // Giới hạn dung lượng body JSON tối đa: 1 MB cho API Git thường; 32 MB cho API phân tích/xuất mã nguồn.
    public const MAX_BODY = 1_048_576; // 1 MB
    public const MAX_ANALYSIS_BODY = 33_554_432; // 32 MB

    // Bộ nhớ đệm lưu kết quả giải mã JSON sau lần đọc đầu tiên, tránh phải `json_decode` lặp lại nhiều lần.
    /** @var array<string, mixed>|null */
    private ?array $json = null;

    /**
     * Chức năng: Khởi tạo đối tượng `Request` từ dữ liệu server, query và body đã truyền vào.
     *   (Nhận dữ liệu qua tham số thay vì đọc thẳng biến toàn cục để dễ viết unit test).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *     + `$server` (array<string, mixed>): Mảng thông tin môi trường HTTP (tương tự `$_SERVER`).
     *     + `$query` (array<string, mixed>): Mảng tham số trên URL (tương tự `$_GET`).
     *     + `$body` (string): Chuỗi nội dung thô gửi kèm trong body (mặc định chuỗi rỗng).
     *   - Đầu ra: Đối tượng `Request` bất biến (dữ liệu đầu vào là `readonly`).
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài; chỉ lưu các tham số vào thuộc tính nội bộ.
     *
     * Cách hoạt động:
     *   - Bước 1: PHP tự động gán `$server`, `$query`, `$body` vào các thuộc tính `private readonly`.
     *
     * @param array<string, mixed> $server Thông tin chung của yêu cầu (method, địa chỉ, header).
     * @param array<string, mixed> $query  Các tham số trên địa chỉ.
     * @param string               $body   Dữ liệu gửi kèm (dạng chữ, chưa giải mã).
     */
    public function __construct(
        private readonly array $server,
        private readonly array $query,
        private readonly string $body = '',
    ) {
    }

    /**
     * Chức năng: Tạo một phiếu yêu cầu `Request` từ yêu cầu HTTP thật đang chạy trong PHP.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$maxBody` (int): Ngưỡng dung lượng tối đa cho phép đọc từ body (mặc định 1 MB).
     *   - Đầu ra: Đối tượng `Request` chứa `$_SERVER`, `$_GET` và nội dung body (nếu là POST).
     *
     * Gọi đến đâu:
     *   - Gọi `file_get_contents('php://input', ...)` để đọc luồng dữ liệu POST.
     *   - Gọi `new self(...)` để khởi tạo đối tượng `Request`.
     *
     * Cách hoạt động:
     *   - Bước 1: Mặc định đặt `$body = ''`.
     *   - Bước 2: Nếu `REQUEST_METHOD` là `POST`, đọc tối đa `$maxBody + 1` byte từ `php://input`.
     *     (Đọc dư đúng 1 byte giúp hàm `json()` sau đó nhận biết chính xác yêu cầu đã vượt quá giới hạn
     *     mà vẫn tránh đọc hàng trăm MB làm tràn bộ nhớ máy chủ).
     *   - Bước 3: Trả về `new self($_SERVER, $_GET, $body)`.
     */
    public static function fromGlobals(int $maxBody = self::MAX_BODY): self
    {
        $body = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = (string) file_get_contents('php://input', false, null, 0, $maxBody + 1);
        }

        return new self($_SERVER, $_GET, $body);
    }

    /**
     * Chức năng: Lấy phần đường dẫn (path) của địa chỉ URL, bỏ hết phần tham số `?key=val`.
     *   Ví dụ: `"/api/log?limit=5"` -> `"/api/log"`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (đọc từ `$this->server['REQUEST_URI']`).
     *   - Đầu ra: `?string` — chuỗi đường dẫn nếu phân tích được, hoặc `null` nếu URL hỏng.
     *
     * Gọi đến đâu:
     *   - Gọi hàm chuẩn PHP `parse_url(..., PHP_URL_PATH)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy `REQUEST_URI` từ `$this->server` (mặc định `'/'`).
     *   - Bước 2: Dùng `parse_url` trích riêng phần đường dẫn.
     *   - Bước 3: Nếu kết quả là chuỗi hợp lệ thì trả về, ngược lại trả về `null`.
     */
    public function path(): ?string
    {
        $path = parse_url((string) ($this->server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        return is_string($path) ? $path : null;
    }

    /**
     * Chức năng: Lấy phương thức gọi HTTP (ví dụ: `GET`, `POST`, `PUT`...) ở dạng chữ IN HOA.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (đọc từ `$this->server['REQUEST_METHOD']`).
     *   - Đầu ra: `string` — tên phương thức viết hoa (mặc định `'GET'` nếu không có).
     *
     * Gọi đến đâu:
     *   - Gọi hàm chuẩn PHP `strtoupper()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Đọc `REQUEST_METHOD` từ `$this->server`, nếu thiếu thì dùng `'GET'`.
     *   - Bước 2: Chuyển sang chữ in hoa và trả về.
     */
    public function method(): string
    {
        return strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
    }

    /**
     * Chức năng: Đọc giá trị của một HTTP header bất kỳ theo tên (không phân biệt hoa/thường),
     *   ví dụ `header('Host')` hoặc `header('Content-Type')`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$name` (string): Tên header cần đọc.
     *   - Đầu ra: `?string` — giá trị chuỗi của header, hoặc `null` nếu trình duyệt không gửi header này.
     *
     * Gọi đến đâu:
     *   - Gọi `str_replace()`, `strtoupper()`, `strcasecmp()`, `is_string()` của PHP.
     *
     * Cách hoạt động:
     *   - Bước 1: Đổi tên header sang quy ước lưu trong `$_SERVER` của PHP (thay `-` bằng `_`, viết hoa,
     *     thêm tiền tố `HTTP_`, ví dụ `Content-Type` -> `HTTP_CONTENT_TYPE`).
     *   - Bước 2: Tra trong `$this->server`. Riêng với `Content-Type`, máy chủ PHP tích hợp (`php -S`)
     *     lại lưu ở khóa `CONTENT_TYPE` (không có tiền tố `HTTP_`), nên kiểm tra dự phòng thêm khóa này.
     *   - Bước 3: Trả về giá trị nếu là chuỗi, ngược lại trả về `null`.
     */
    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $this->server[$key] ?? null;
        // Máy chủ PHP tích hợp (php -S) đặt Content-Type ở khóa CONTENT_TYPE thay vì HTTP_CONTENT_TYPE.
        if ($value === null && strcasecmp($name, 'Content-Type') === 0) {
            $value = $this->server['CONTENT_TYPE'] ?? null;
        }

        return is_string($value) ? $value : null;
    }

    /**
     * Chức năng: Bắt buộc yêu cầu hiện tại phải dùng đúng một trong các phương thức HTTP cho phép
     *   (ví dụ `requireMethod('POST')` hoặc `requireMethod('GET', 'POST')`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `...$allowed` (string): Một hoặc nhiều tên phương thức HTTP được chấp nhận.
     *   - Đầu ra: Không trả về gì (`void`) nếu hợp lệ; nếu sai sẽ ném `HttpException` mã 405.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->method()`, `in_array()`, `implode()`.
     *   - Ném `HttpException` (mã 405 Method Not Allowed kèm header `Allow`).
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra phương thức hiện tại có nằm trong danh sách `$allowed` hay không. Nếu có -> thoát sớm (hợp lệ).
     *   - Bước 2: Nếu không khớp -> ghép danh sách các method hợp lệ thành chuỗi và ném lỗi 405 kèm header `Allow`.
     *
     * @throws HttpException 405 khi method không nằm trong danh sách
     */
    public function requireMethod(string ...$allowed): void
    {
        if (in_array($this->method(), $allowed, true)) {
            return;
        }

        $list = implode(', ', $allowed);
        throw new HttpException("Yêu cầu method {$list}.", 405, [], ['Allow' => $list]);
    }

    // --- Nhóm hàm đọc tham số trên địa chỉ (query string), vd. "?cwd=/home/a&limit=20" ---

    /**
     * Chức năng: Lấy một tham số dạng chuỗi từ thanh địa chỉ (query string).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$key` (string): Tên tham số trên URL (ví dụ `'cwd'`, `'file'`, `'owner'`).
     *   - Đầu ra: `?string` — giá trị chuỗi, hoặc `null` nếu không truyền hoặc truyền chuỗi rỗng `""`.
     *
     * Gọi đến đâu:
     *   - Ném `HttpException` (mã 400) nếu tham số bị gửi sai kiểu (ví dụ gửi mảng `?key[]=a`).
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy `$this->query[$key]`. Nếu không có (`null`) -> trả về `null`.
     *   - Bước 2: Nếu giá trị không phải chuỗi (ví dụ người gọi gửi dạng mảng) -> ném `HttpException` báo không hợp lệ.
     *   - Bước 3: Nếu là chuỗi rỗng `''` thì quy ước thành `null`, còn lại trả về đúng chuỗi đó.
     */
    public function query(string $key): ?string
    {
        $value = $this->query[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new HttpException("Tham số {$key} không hợp lệ.");
        }

        return $value === '' ? null : $value;
    }

    /**
     * Chức năng: Lấy một tham số dạng số nguyên từ thanh địa chỉ (cho phép vắng mặt).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$key` (string): Tên tham số (ví dụ `'limit'`, `'page'`, `'lineStart'`).
     *   - Đầu ra: `?int` — số nguyên đã ép kiểu, hoặc `null` nếu không truyền/rỗng.
     *
     * Gọi đến đâu:
     *   - Gọi `is_scalar()` và `filter_var(..., FILTER_VALIDATE_INT)` của PHP.
     *   - Ném `HttpException` (mã 400) nếu giá trị không phải số nguyên hợp lệ (vd. `"abc"`, `"1.5"`).
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu tham số vắng mặt hoặc bằng `''` -> trả về `null`.
     *   - Bước 2: Kiểm tra giá trị phải là kiểu vô hướng và vượt qua bộ lọc `FILTER_VALIDATE_INT`; nếu sai -> ném lỗi 400.
     *   - Bước 3: Ép kiểu sang `(int)` và trả về.
     */
    public function queryIntOrNull(string $key): ?int
    {
        $value = $this->query[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new HttpException("Tham số {$key} phải là số nguyên.");
        }

        return (int) $value;
    }

    /**
     * Chức năng: Lấy một tham số dạng số nguyên từ thanh địa chỉ, có giá trị mặc định khi không truyền.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *     + `$key` (string): Tên tham số trên URL.
     *     + `$default` (int): Giá trị mặc định sẽ dùng nếu tham số vắng mặt.
     *   - Đầu ra: `int` — số nguyên đọc được hoặc `$default`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->queryIntOrNull($key)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Gọi `queryIntOrNull($key)`; nếu nhận về `null` thì dùng toán tử `??` để trả về `$default`.
     */
    public function queryInt(string $key, int $default): int
    {
        return $this->queryIntOrNull($key) ?? $default;
    }

    // --- Nhóm hàm đọc dữ liệu gửi kèm dạng JSON (body), vd. {"message": "Sửa lỗi", "all": true} ---

    /**
     * Chức năng: Giải mã toàn bộ nội dung body JSON của yêu cầu thành mảng PHP (`tên => giá trị`),
     *   đồng thời kiểm tra giới hạn dung lượng và cú pháp JSON.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$maxBody` (?int): Giới hạn kích thước tối đa tính theo byte (`null` -> dùng mặc định `MAX_BODY` = 1 MB).
     *   - Đầu ra: `array<string, mixed>` — mảng dữ liệu JSON đã giải mã.
     *
     * Gọi đến đâu:
     *   - Gọi `strlen()`, `json_decode(..., JSON_THROW_ON_ERROR)`.
     *   - Ném `HttpException`: mã 413 (vượt giới hạn dung lượng) hoặc mã 400 (JSON lỗi cú pháp hoặc không phải object/array).
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu đã từng giải mã rồi (`$this->json !== null`) -> trả ngay kết quả đã lưu đệm.
     *   - Bước 2: Kiểm tra độ dài `$this->body` so với `$limit`. Nếu vượt quá -> tính số MB và ném lỗi 413.
     *   - Bước 3: Giải mã JSON bằng `json_decode`; nếu sai cú pháp (`\JsonException`) -> ném lỗi 400 dễ hiểu.
     *   - Bước 4: Đảm bảo kết quả là một mảng (`is_array`, tức JSON object/array chứ không phải số/chuỗi đơn lẻ).
     *   - Bước 5: Lưu kết quả vào `$this->json` rồi trả về.
     *
     * @return array<string, mixed>
     */
    public function json(?int $maxBody = null): array
    {
        if ($this->json !== null) {
            return $this->json;
        }
        $limit = $maxBody ?? self::MAX_BODY;
        if (strlen($this->body) > $limit) {
            $limitMb = (int) max(1, round($limit / 1_048_576));
            throw new HttpException("Body vượt quá {$limitMb} MB.", 413);
        }

        try {
            $data = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new HttpException('Nội dung JSON không hợp lệ.');
        }
        if (!is_array($data)) {
            throw new HttpException('Body phải là JSON object.');
        }

        return $this->json = $data;
    }

    /**
     * Chức năng: Lấy một trường dạng chuỗi ký tự trong JSON body.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$key` (string): Tên trường trong JSON (ví dụ `'message'`, `'owner'`, `'branch'`).
     *   - Đầu ra: `?string` — giá trị chuỗi, hoặc `null` nếu trường không tồn tại hoặc mang giá trị `null`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->json()` và ném `HttpException` (mã 400) nếu giá trị tồn tại nhưng không phải chuỗi.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy mảng dữ liệu từ `$this->json()`.
     *   - Bước 2: Nếu không có khóa `$key` hoặc giá trị là `null` -> trả về `null`.
     *   - Bước 3: Kiểm tra `is_string()`; nếu sai kiểu (vd. gửi số hoặc mảng) -> ném lỗi 400.
     *   - Bước 4: Trả về chuỗi hợp lệ.
     */
    public function bodyString(string $key): ?string
    {
        $data = $this->json();
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        if (!is_string($data[$key])) {
            throw new HttpException("Tham số {$key} phải là chuỗi.");
        }

        return $data[$key];
    }

    /**
     * Chức năng: Lấy một trường dạng đúng/sai (boolean — bật/tắt) trong JSON body.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$key` (string): Tên trường trong JSON (ví dụ `'all'`, `'amend'`, `'private'`).
     *   - Đầu ra: `bool` — `true` hoặc `false` (mặc định `false` nếu trường không được gửi).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->json()` và ném `HttpException` (mã 400) nếu giá trị không thuộc tập hợp hợp lệ.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy giá trị tại `$key` (không có thì mặc định `false`).
     *   - Bước 2: Nếu đã là `bool` -> trả về luôn.
     *   - Bước 3: Chấp nhận thêm dạng số/chuỗi phổ biến: `1` hoặc `'1'` -> `true`; `0` hoặc `'0'` -> `false`.
     *   - Bước 4: Bất kỳ giá trị lạ nào khác (vd. `"yes"`, `2`, mảng) -> ném lỗi 400.
     */
    public function bodyBool(string $key): bool
    {
        $value = $this->json()[$key] ?? false;
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 1 || $value === '1') {
            return true;
        }
        if ($value === 0 || $value === '0') {
            return false;
        }

        throw new HttpException("Tham số {$key} phải là boolean.");
    }

    /**
     * Chức năng: Lấy một danh sách các chuỗi ký tự từ JSON body (ví dụ: `"paths": ["a.txt", "b.txt"]`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$key` (string): Tên trường chứa mảng chuỗi trong JSON (ví dụ `'paths'`, `'files'`).
     *   - Đầu ra: `list<string>` — mảng chỉ mục liên tục gồm các chuỗi (mặc định `[]` nếu không truyền).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->json()` và ném `HttpException` (mã 400) nếu không phải mảng hoặc có phần tử không phải chuỗi.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy `$this->json()[$key]` (vắng mặt thì mặc định mảng rỗng `[]`).
     *   - Bước 2: Kiểm tra giá trị phải là mảng (`is_array`); sai -> ném lỗi 400.
     *   - Bước 3: Duyệt từng phần tử, xác nhận mỗi phần tử đều là `string` rồi gom vào danh sách `$list`.
     *   - Bước 4: Trả về `$list`.
     *
     * @return list<string>
     */
    public function bodyStringList(string $key): array
    {
        $value = $this->json()[$key] ?? [];
        if (!is_array($value)) {
            throw new HttpException("Tham số {$key} phải là mảng chuỗi.");
        }

        $list = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new HttpException("Tham số {$key} chỉ chứa chuỗi.");
            }
            $list[] = $item;
        }

        return $list;
    }

    /**
     * Chức năng: Lấy đường dẫn thư mục làm việc (`cwd` = current working directory) mà người dùng đang chọn.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (tự đọc từ body hoặc query tùy theo phương thức HTTP).
     *   - Đầu ra: `?string` — đường dẫn thư mục người dùng gửi lên, hoặc `null` nếu không chỉ định.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->method()`, `$this->bodyString('cwd')`, `$this->query('cwd')`.
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu là yêu cầu `POST`, ưu tiên tìm khóa `cwd` trong JSON body trước; nếu không có mới tìm trên query URL.
     *   - Bước 2: Nếu là yêu cầu khác (`GET`), chỉ đọc tham số `cwd` trên query URL.
     */
    public function cwd(): ?string
    {
        if ($this->method() === 'POST') {
            return $this->bodyString('cwd') ?? $this->query('cwd');
        }

        return $this->query('cwd');
    }
}
