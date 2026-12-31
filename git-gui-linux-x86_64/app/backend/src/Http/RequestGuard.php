<?php

declare(strict_types=1);

namespace App\Http;

/*
 * "BẢO VỆ" ĐỨNG CỬA: chỉ cho qua yêu cầu đến từ chính trang Git GUI trên máy này.
 *
 * Vì sao cần? Ứng dụng có thể chạy lệnh git trên máy bạn. Nếu không chặn, một trang web độc hại
 * bạn vô tình mở có thể lén gửi yêu cầu tới http://localhost và điều khiển ứng dụng.
 *
 * 3 lớp kiểm tra:
 *   1. Host (địa chỉ được gọi tới) phải là localhost/127.0.0.1/[::1] -> chống mẹo "DNS rebinding"
 *      (trang lạ dùng tên miền của nó nhưng trỏ về máy bạn).
 *   2. Nếu trình duyệt gửi kèm Origin (trang nào đang gọi), nó phải trùng với Host -> trang khác bị chặn.
 *   3. Yêu cầu gửi dữ liệu (POST) phải ở dạng JSON -> trình duyệt sẽ không cho trang lạ gửi kiểu này
 *      nếu chưa được phép (cơ chế bảo vệ có sẵn tên là CORS).
 */
final class RequestGuard
{
    // Các "tên máy" mặc định được chấp nhận: đều có nghĩa là "chính máy này".
    public const DEFAULT_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * @param list<string> $allowedHosts Các tên máy được chấp nhận.
     */
    public function __construct(private readonly array $allowedHosts = self::DEFAULT_HOSTS)
    {
    }

    /**
     * Kiểm tra một yêu cầu theo 3 lớp ở trên. Hợp lệ thì không làm gì; không hợp lệ thì báo lỗi (chặn lại).
     *
     * @throws HttpException 403 hoặc 415 khi request bị chặn
     */
    public function check(Request $request): void
    {
        // Lớp 1: lấy Host, bỏ phần cổng (vd. "localhost:8000" -> "localhost"), so với danh sách cho phép.
        $host = strtolower($request->header('Host') ?? '');
        $hostname = (string) preg_replace('/:\d+$/', '', $host);
        if (!in_array($hostname, $this->allowedHosts, true)) {
            throw new HttpException("Host không được phép: {$host}. Hãy mở bằng http://localhost.", 403);
        }

        // Lớp 2: Origin dạng "http://localhost:8000" -> lấy "localhost:8000" để so với Host.
        $origin = $request->header('Origin');
        if ($origin !== null && $origin !== '') {
            $originHost = parse_url($origin, PHP_URL_HOST);
            $originPort = parse_url($origin, PHP_URL_PORT);
            $originHostPort = strtolower(($originHost ?? '') . ($originPort !== null ? ':' . $originPort : ''));
            if ($originHostPort !== $host) {
                throw new HttpException('Request từ trang khác bị chặn.', 403);
            }
        }

        // Lớp 3: yêu cầu POST phải khai báo dữ liệu là JSON.
        if ($request->method() === 'POST') {
            $type = strtolower($request->header('Content-Type') ?? '');
            if (!str_starts_with($type, 'application/json')) {
                throw new HttpException('Yêu cầu Content-Type: application/json.', 415);
            }
        }
    }
}
