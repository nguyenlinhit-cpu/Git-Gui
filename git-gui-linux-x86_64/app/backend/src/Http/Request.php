<?php

declare(strict_types=1);

namespace App\Http;

/*
 * "PHIẾU YÊU CẦU" TỪ TRÌNH DUYỆT, đã được gói gọn cho dễ đọc.
 *
 * Một yêu cầu gồm:
 *   - method : cách gọi. GET = "cho tôi xem" (chỉ đọc), POST = "làm việc này giúp tôi" (có thay đổi).
 *   - path   : địa chỉ, vd. "/api/status".
 *   - header : các dòng thông tin kèm theo (Host, Origin, Content-Type, ...).
 *   - query  : tham số trên địa chỉ, vd. "/api/log?limit=20" -> limit = 20.
 *   - body   : dữ liệu gửi kèm (với POST), ở đây luôn là JSON.
 *
 * Mỗi hàm "lấy tham số" bên dưới đều KIỂM TRA kiểu dữ liệu: gửi sai (vd. chữ thay vì số)
 * thì báo lỗi rõ ràng ngay, không để lỗi lọt sâu vào trong.
 *
 * Dữ liệu được truyền vào khi tạo (thay vì đọc thẳng biến toàn cục của PHP) để có thể viết test.
 */
final class Request
{
    // Dữ liệu gửi kèm tối đa 1 MB cho API Git; tối đa 32 MB cho API phân tích/xuất codebase.
    public const MAX_BODY = 1_048_576; // 1 MB
    public const MAX_ANALYSIS_BODY = 33_554_432; // 32 MB

    // Nơi cất body JSON sau lần đọc đầu tiên, để các lần sau không phải đọc lại.
    /** @var array<string, mixed>|null */
    private ?array $json = null;

    /**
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

    // Tạo phiếu yêu cầu từ yêu cầu THẬT đang được máy chủ PHP xử lý.
    // Với POST thì đọc dữ liệu gửi kèm, nhưng chỉ đọc tối đa $maxBody + 1 byte (đủ để biết là đã vượt giới hạn).
    public static function fromGlobals(int $maxBody = self::MAX_BODY): self
    {
        $body = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = (string) file_get_contents('php://input', false, null, 0, $maxBody + 1);
        }

        return new self($_SERVER, $_GET, $body);
    }

    // Lấy phần đường dẫn của địa chỉ, bỏ tham số. Vd. "/api/log?limit=5" -> "/api/log".
    public function path(): ?string
    {
        $path = parse_url((string) ($this->server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        return is_string($path) ? $path : null;
    }

    // Cách gọi (GET, POST, ...), viết hoa. Không có thì coi là GET.
    public function method(): string
    {
        return strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
    }

    // Đọc một dòng thông tin kèm theo (header) theo tên, vd. header('Host'). Không có thì trả về null.
    // PHP cất header dưới tên kiểu "HTTP_HOST", nên phải đổi tên trước khi tra.
    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $this->server[$key] ?? null;
        // php -S đặt Content-Type ở CONTENT_TYPE thay vì HTTP_CONTENT_TYPE.
        if ($value === null && strcasecmp($name, 'Content-Type') === 0) {
            $value = $this->server['CONTENT_TYPE'] ?? null;
        }

        return is_string($value) ? $value : null;
    }

    /**
     * Bắt buộc yêu cầu phải được gọi bằng một trong các cách cho phép,
     * vd. requireMethod('POST') = chỉ nhận POST. Sai thì báo lỗi 405 kèm danh sách cách đúng.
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

    // --- Tham số trên địa chỉ (query string), vd. "?cwd=/home/a&limit=20" ---

    // Lấy một tham số dạng chữ. Không có hoặc rỗng -> null. Gửi sai kiểu (vd. dạng danh sách) -> báo lỗi.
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

    // Lấy một tham số dạng số nguyên. Không có -> null. Không phải số nguyên (vd. "abc", "1.5") -> báo lỗi.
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

    // Giống trên, nhưng không có thì dùng giá trị mặc định $default.
    public function queryInt(string $key, int $default): int
    {
        return $this->queryIntOrNull($key) ?? $default;
    }

    // --- Dữ liệu gửi kèm dạng JSON (body), vd. {"message": "Sửa lỗi", "all": true} ---

    /**
     * Giải mã toàn bộ body JSON thành danh sách "tên => giá trị".
     * Kiểm tra: không quá 1 MB, đúng cú pháp JSON, và phải là một "object" (dạng {...}).
     * Kết quả được cất lại để lần gọi sau dùng luôn.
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

    // Lấy một giá trị dạng chữ trong body. Không có -> null. Không phải chữ -> báo lỗi.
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

    // Lấy một giá trị đúng/sai (bật/tắt) trong body. Không có -> false (tắt).
    // Chấp nhận true/false, 1/0 và "1"/"0"; giá trị khác -> báo lỗi.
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
     * Lấy một danh sách chữ trong body, vd. "paths": ["a.txt", "b.txt"].
     * Không có -> danh sách rỗng. Không phải danh sách, hoặc có phần tử không phải chữ -> báo lỗi.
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

    // Thư mục người dùng đang chọn ("cwd" = current working directory, thư mục làm việc).
    // Với POST: tìm trong body trước, không có mới tìm trên địa chỉ. Với GET: chỉ tìm trên địa chỉ.
    public function cwd(): ?string
    {
        if ($this->method() === 'POST') {
            return $this->bodyString('cwd') ?? $this->query('cwd');
        }

        return $this->query('cwd');
    }
}
