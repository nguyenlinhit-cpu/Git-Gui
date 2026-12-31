<?php
/**
 * Làm gì: Đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 * Dùng đến:
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 */


declare(strict_types=1);

namespace App\Http;


final class Request
{
    // Giới hạn dung lượng body JSON tối đa: 1 MB cho API Git thường; 32 MB cho API phân tích/xuất mã nguồn.
    public const MAX_BODY = 1_048_576; // 1 MB
    public const MAX_ANALYSIS_BODY = 33_554_432; // 32 MB

    // Bộ nhớ đệm lưu kết quả giải mã JSON sau lần đọc đầu tiên, tránh phải `json_decode` lặp lại nhiều lần.
    /** @var array<string, mixed>|null */
    private ?array $json = null;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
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
     * Làm gì: Đọc yêu cầu mà trình duyệt vừa gửi đến.
     * Cách làm:
     * 1. Lấy cách gửi yêu cầu và thông tin trên thanh địa chỉ.
     * 2. Với nội dung gửi lên, chỉ đọc tới giới hạn cộng thêm một byte để phát hiện dữ liệu quá lớn.
     * 3. Gom các phần đó để những hàm đọc thông tin dùng chung.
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
     * Làm gì: Lấy phần đường dẫn (đường dẫn) của địa chỉ URL, bỏ hết phần thông tin đưa vào ?key=val.
     */
    public function path(): ?string
    {
        $path = parse_url((string) ($this->server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        return is_string($path) ? $path : null;
    }

    /**
     * Làm gì: Lấy phương thức gọi HTTP (ví dụ: GET, POST, PUT...) ở dạng chữ IN HOA.
     */
    public function method(): string
    {
        return strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
    }

    /**
     * Làm gì: Đọc một thông tin đi kèm yêu cầu theo tên.
     * Cách làm:
     * 1. Đổi tên cần tìm sang cách PHP lưu thông tin yêu cầu.
     * 2. Xử lý riêng tên loại nội dung và chỉ nhận giá trị dạng chữ.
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
     * Làm gì: Bắt buộc yêu cầu hiện tại phải dùng đúng một trong các phương thức HTTP cho phép (ví dụ hoặc ).
     * Cách làm:
     * 1. Kiểm tra phương thức hiện tại có nằm trong danh sách allowed hay không. Nếu có -> thoát sớm (hợp lệ).
     * 2. Nếu không khớp -> ghép danh sách các method hợp lệ thành chuỗi và ném lỗi 405 kèm header Allow.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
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
     * Làm gì: Đọc một giá trị dạng chữ trên thanh địa chỉ.
     * Cách làm:
     * 1. Tìm giá trị theo tên được yêu cầu.
     * 2. Nếu không có hoặc rỗng thì xem như chưa cung cấp; nếu sai kiểu thì báo lỗi.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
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
     * Làm gì: Đọc một số nguyên trên thanh địa chỉ nếu người dùng có cung cấp.
     * Cách làm:
     * 1. Cho phép không điền hoặc để trống.
     * 2. Nếu đã điền thì phải là số nguyên hợp lệ; sai thì báo lỗi.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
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
     * Làm gì: Lấy một thông tin đưa vào dạng số nguyên từ thanh địa chỉ, có giá trị mặc định khi không truyền.
     */
    public function queryInt(string $key, int $default): int
    {
        return $this->queryIntOrNull($key) ?? $default;
    }

    // --- Nhóm hàm đọc dữ liệu gửi kèm dạng JSON (body), vd. {"message": "Sửa lỗi", "all": true} ---

    /**
     * Làm gì: Đọc nội dung dữ liệu mà giao diện gửi lên.
     * Cách làm:
     * 1. Dùng lại dữ liệu đã đọc trong cùng yêu cầu nếu có.
     * 2. Kiểm tra dung lượng rồi đọc văn bản JSON (cách ghi dữ liệu theo tên và giá trị).
     * 3. Từ chối dữ liệu sai hoặc không phải một bộ thông tin có tên; ghi nhớ kết quả hợp lệ.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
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
     * Làm gì: Đọc một giá trị dạng chữ trong nội dung gửi lên.
     * Cách làm:
     * 1. Đọc bộ thông tin gửi lên và tìm mục cần.
     * 2. Cho phép mục bị bỏ trống; nếu có giá trị thì bắt buộc là chữ.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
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
     * Làm gì: Đọc một lựa chọn bật hoặc tắt trong nội dung gửi lên.
     * Cách làm:
     * 1. Lấy mục cần dùng, mặc định là tắt khi không có.
     * 2. Nhận đúng hoặc sai và cả cách ghi bằng số 1 hoặc 0.
     * 3. Báo lỗi với cách ghi khác để không hiểu nhầm lựa chọn.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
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
     * Làm gì: Đọc danh sách tên hoặc đường dẫn trong nội dung gửi lên.
     * Cách làm:
     * 1. Lấy danh sách, dùng danh sách rỗng nếu không được cung cấp.
     * 2. Kiểm tra từng mục là chữ hợp lệ rồi gom lại cho nơi.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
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
     * Làm gì: Lấy đường dẫn thư mục làm việc (thư mục làm việc = current working directory) mà người dùng đang chọn.
     * Cách làm:
     * 1. Nếu là yêu cầu POST, ưu tiên tìm khóa thư mục làm việc trong JSON (văn bản dữ liệu theo tên và giá trị) nội dung gửi lên trước; nếu không có mới tìm trên query URL.
     * 2. Nếu là yêu cầu khác (GET), chỉ đọc thông tin đưa vào thư mục làm việc trên query URL.
     */
    public function cwd(): ?string
    {
        if ($this->method() === 'POST') {
            return $this->bodyString('cwd') ?? $this->query('cwd');
        }

        return $this->query('cwd');
    }
}
