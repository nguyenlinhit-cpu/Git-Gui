<?php

declare(strict_types=1);

namespace App\Http;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Http/RequestGuard.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "nhân viên bảo vệ đứng cổng" cho toàn bộ API backend.
 *   Vì ứng dụng Git GUI có quyền chạy lệnh Git và đọc thư mục ngay trên máy tính cá nhân,
 *   nếu không có lớp kiểm soát này thì một trang web lạ độc hại mà bạn vô tình mở trên
 *   trình duyệt có thể âm thầm gửi yêu cầu tới `http://localhost` để điều khiển ứng dụng.
 *   File này áp dụng 3 lớp kiểm tra an ninh (Host, Origin, Content-Type) cho mọi yêu cầu.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi bởi: `backend/router.php` ngay đầu khối `try`, trước khi gọi `ApiController`.
 *   - Gọi tới:
 *     + `Request::header()` và `Request::method()` để đọc thông tin từ phiếu yêu cầu.
 *     + Ném `HttpException` (mã 403 hoặc 415) nếu yêu cầu vi phạm bất kỳ lớp kiểm tra nào.
 *   - Nhận danh sách host hợp lệ từ `backend/config/app.php` (khóa `allowed_hosts`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Khi tạo đối tượng, lưu lại danh sách các tên máy (`allowedHosts`) được chấp nhận.
 *   2. Khi `check($request)` chạy, lần lượt kiểm tra:
 *      - Lớp 1 (Chống DNS rebinding): tên máy trong header `Host` phải nằm trong `allowedHosts`.
 *      - Lớp 2 (Chống giả mạo chéo trang / CSRF): nếu có header `Origin`, tên máy + cổng phải trùng khớp `Host`.
 *      - Lớp 3 (Bắt buộc JSON cho POST): yêu cầu `POST` phải có `Content-Type: application/json`,
 *        buộc trình duyệt kích hoạt cơ chế bảo vệ CORS nếu có trang lạ cố gửi lệnh thay đổi dữ liệu.
 * ============================================================================
 */
final class RequestGuard
{
    // Các "tên máy" mặc định được chấp nhận: tất cả đều đại diện cho chính máy tính cục bộ này.
    public const DEFAULT_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * Chức năng: Khởi tạo nhân viên bảo vệ với danh sách tên máy (host) được phép truy cập.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$allowedHosts` (list<string>): Danh sách tên miền/IP được chấp nhận (mặc định dùng `DEFAULT_HOSTS`).
     *   - Đầu ra: Đối tượng `RequestGuard` sẵn sàng kiểm tra yêu cầu.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài; chỉ lưu `$allowedHosts` vào thuộc tính chỉ đọc của lớp.
     *
     * Cách hoạt động:
     *   - Bước 1: Gán danh sách tên máy cho phép vào thuộc tính `$this->allowedHosts`.
     *
     * @param list<string> $allowedHosts Các tên máy được chấp nhận.
     */
    public function __construct(private readonly array $allowedHosts = self::DEFAULT_HOSTS)
    {
    }

    /**
     * Chức năng: Kiểm tra một yêu cầu HTTP qua đủ 3 lớp bảo mật (Host, Origin, Content-Type).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$request` (Request): Phiếu yêu cầu cần thẩm định.
     *   - Đầu ra: Không trả về gì (`void`) nếu yêu cầu an toàn; nếu vi phạm sẽ ném ngoại lệ `HttpException` để chặn ngay.
     *
     * Gọi đến đâu:
     *   - Gọi `$request->header('Host')`, `$request->header('Origin')`, `$request->header('Content-Type')`, `$request->method()`.
     *   - Gọi hàm PHP `preg_replace()`, `in_array()`, `parse_url()`, `str_starts_with()`.
     *   - Ném `HttpException` (403 Forbidden hoặc 415 Unsupported Media Type) khi phát hiện bất thường.
     *
     * Cách hoạt động:
     *   - Bước 1 (Lớp 1 - Kiểm tra Host): Đọc header `Host`, đổi sang chữ thường, dùng regex `/:\d+$/` cắt bỏ
     *     phần số cổng ở cuối (vd. `localhost:8000` -> `localhost`). Nếu không nằm trong `$this->allowedHosts` -> ném lỗi 403.
     *   - Bước 2 (Lớp 2 - Kiểm tra Origin): Nếu trình duyệt có gửi header `Origin` (vd. `http://localhost:8000`),
     *     tách phần host và cổng của Origin rồi ghép lại thành `host:port` (chữ thường). Nếu khác với `Host` -> ném lỗi 403.
     *   - Bước 3 (Lớp 3 - Kiểm tra Content-Type cho POST): Nếu là yêu cầu `POST` (có thể làm thay đổi dữ liệu/chạy lệnh),
     *     bắt buộc header `Content-Type` phải bắt đầu bằng `application/json`. Sai định dạng -> ném lỗi 415.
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
