<?php

declare(strict_types=1);

namespace App\Http;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Http/HttpException.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa "phiếu báo lỗi HTTP" (`HttpException`) dùng khi yêu cầu từ trình duyệt
 *   không hợp lệ (ví dụ: thiếu tham số, gửi sai kiểu dữ liệu, gọi nhầm GET/POST,
 *   dữ liệu vượt giới hạn dung lượng, hoặc bị lớp bảo vệ chặn lại).
 *   Mỗi phiếu báo lỗi mang theo câu thông báo tiếng Việt, mã trạng thái HTTP chuẩn
 *   (400, 403, 405, 413, 415, 500, 501...), dữ liệu bổ sung và header HTTP phụ nếu cần.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được ném ra (throw) bởi: `Request`, `RequestGuard`, và `ApiController`.
 *   - Được bắt lại (catch) bởi: `backend/router.php` (để gửi lỗi về cho frontend qua `JsonResponse::send()`).
 *   - Kế thừa từ: `\RuntimeException` có sẵn của PHP.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Khi một hàm phát hiện yêu cầu sai, nó tạo đối tượng `HttpException` và ném ra.
 *   Luồng xử lý lập tức dừng lại và nhảy về khối `catch (HttpException $ex)` trong
 *   `router.php`, nơi đọc `$ex->getMessage()`, `$ex->status`, `$ex->extra`, `$ex->headers`
 *   để gửi phản hồi lỗi chuẩn JSON về trình duyệt.
 * ============================================================================
 */
final class HttpException extends \RuntimeException
{
    /**
     * Chức năng: Khởi tạo một "phiếu báo lỗi HTTP" chứa thông báo, mã lỗi, dữ liệu phụ và header phụ.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *     + `$message` (string): Câu báo lỗi dễ hiểu dành cho người dùng/giao diện.
     *     + `$status` (int): Mã trạng thái HTTP (mặc định 400 = Yêu cầu không hợp lệ).
     *     + `$extra` (array<string, mixed>): Dữ liệu phụ sẽ được gộp thêm vào JSON lỗi trả về
     *       (ví dụ: gửi kèm thông tin Git khi thư mục chọn bị lỗi, hoặc cờ `['unsupported' => true]`).
     *     + `$headers` (array<string, string>): Các header HTTP cần gửi kèm (ví dụ: `['Allow' => 'POST']` khi lỗi 405).
     *   - Đầu ra: Đối tượng `HttpException` có các thuộc tính chỉ đọc (`status`, `extra`, `headers`).
     *
     * Gọi đến đâu:
     *   - Gọi `parent::__construct($message)` của lớp cha `\RuntimeException` để lưu nội dung thông báo lỗi.
     *
     * Cách hoạt động:
     *   - Bước 1: PHP tự động gán các tham số `$status`, `$extra`, `$headers` vào các thuộc tính `public readonly` của đối tượng.
     *   - Bước 2: Gọi hàm khởi tạo của `\RuntimeException` để ghi nhận câu thông báo lỗi `$message`.
     *
     * @param string $message Câu báo lỗi cho người dùng.
     * @param int $status Mã trạng thái HTTP (mặc định 400 = yêu cầu sai).
     * @param array<string, mixed> $extra Dữ liệu thêm vào JSON lỗi
     * @param array<string, string> $headers Header HTTP thêm vào response
     */
    public function __construct(
        string $message,
        public readonly int $status = 400,
        public readonly array $extra = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
