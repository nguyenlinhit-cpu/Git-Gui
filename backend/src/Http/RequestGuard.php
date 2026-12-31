<?php
/**
 * Làm gì: Chặn yêu cầu đến từ trang lạ hoặc gửi sai loại dữ liệu.
 * Dùng đến:
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http;


final class RequestGuard
{
    // Các "tên máy" mặc định được chấp nhận: tất cả đều đại diện cho chính máy tính cục bộ này.
    public const DEFAULT_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để chặn yêu cầu đến từ trang lạ hoặc gửi sai loại dữ liệu.
     *
     * @param list<string> $allowedHosts Các tên máy được chấp nhận.
     */
    public function __construct(private readonly array $allowedHosts = self::DEFAULT_HOSTS)
    {
    }

    /**
     * Làm gì: Chặn yêu cầu từ trang lạ hoặc gửi dữ liệu sai loại.
     * Cách làm:
     * 1. Kiểm tra địa chỉ máy mà yêu cầu muốn truy cập có nằm trong danh sách được phép không.
     * 2. Nếu có thông tin trang gửi thì yêu cầu trang đó cùng địa chỉ với ứng dụng.
     * 3. Với thao tác gửi dữ liệu, bắt buộc dùng loại nội dung mà ứng dụng đọc được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     *
     * @throws HttpException 403 hoặc 415 khi request bị chặn
     */
    public function check(Request $request): void
    {
        // Lớp 1: Lấy header Host và cắt bỏ phần ":số_cổng" ở cuối (vd. "localhost:8000" -> "localhost") để so khớp.
        $host = strtolower($request->header('Host') ?? '');
        $hostname = (string) preg_replace('/:\d+$/', '', $host);
        if (!in_array($hostname, $this->allowedHosts, true)) {
            throw new HttpException("Host không được phép: {$host}. Hãy mở bằng http://localhost.", 403);
        }

        // Lớp 2: Nếu trình duyệt gửi Origin (trang nguồn đang gọi API), kiểm tra host:port của Origin phải khớp đúng Host.
        $origin = $request->header('Origin');
        if ($origin !== null && $origin !== '') {
            $originHost = parse_url($origin, PHP_URL_HOST);
            $originPort = parse_url($origin, PHP_URL_PORT);
            $originHostPort = strtolower(($originHost ?? '') . ($originPort !== null ? ':' . $originPort : ''));
            if ($originHostPort !== $host) {
                throw new HttpException('Request từ trang khác bị chặn.', 403);
            }
        }

        // Lớp 3: Yêu cầu POST bắt buộc phải khai báo dữ liệu là JSON (ngăn form HTML thông thường từ trang lạ tự gửi).
        if ($request->method() === 'POST') {
            $type = strtolower($request->header('Content-Type') ?? '');
            if (!str_starts_with($type, 'application/json')) {
                throw new HttpException('Yêu cầu Content-Type: application/json.', 415);
            }
        }
    }
}
