<?php

declare(strict_types=1);

namespace App\Http;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Http/JsonResponse.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Đóng gói và gửi câu trả lời từ máy chủ (backend) về lại trình duyệt (frontend)
 *   dưới định dạng JSON (kiểu văn bản có cấu trúc, ví dụ: `{"ok": true, "status": {...}}`).
 *   Nhờ chuẩn hóa ở một nơi duy nhất, giao diện web luôn nhận được đúng mã trạng thái HTTP,
 *   đúng kiểu nội dung UTF-8 và giữ nguyên dấu tiếng Việt rõ ràng.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi bởi: `backend/router.php` (cả nhánh trả kết quả thành công lẫn tất cả các nhánh báo lỗi).
 *   - Gọi tới: Các hàm HTTP/JSON có sẵn của PHP gồm `http_response_code()`, `header()`, và `json_encode()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Nhận mảng dữ liệu PHP, mã HTTP (mặc định 200) và danh sách header phụ (nếu có),
 *   thiết lập phản hồi HTTP, rồi chuyển mảng thành chuỗi JSON và in thẳng ra luồng trả về cho trình duyệt.
 * ============================================================================
 */
final class JsonResponse
{
    /**
     * Chức năng: Gửi dữ liệu phản hồi dưới dạng JSON về cho trình duyệt.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *     + `$data` (array<string, mixed>): Mảng dữ liệu cần chuyển thành JSON (vd. `['ok' => true, ...]`).
     *     + `$status` (int): Mã trạng thái HTTP (mặc định 200 = thành công; 400/403/405/500... khi có lỗi).
     *     + `$headers` (array<string, string>): Danh sách header phụ cần gửi kèm (vd. `['Allow' => 'POST']`).
     *   - Đầu ra: Không trả giá trị (`void`); trực tiếp thiết lập HTTP header và in chuỗi JSON ra output.
     *
     * Gọi đến đâu:
     *   - Gọi hàm chuẩn PHP: `http_response_code()`, `header()`, `json_encode()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Đặt mã trạng thái HTTP bằng `http_response_code($status)`.
     *   - Bước 2: Gửi header `Content-Type: application/json; charset=utf-8` để trình duyệt hiểu đây là JSON UTF-8.
     *   - Bước 3: Duyệt vòng lặp qua `$headers` (nếu có) để gắn từng header phụ vào phản hồi.
     *   - Bước 4: Mã hóa mảng `$data` thành JSON với 2 cờ bảo đảm an toàn:
     *     + `JSON_UNESCAPED_UNICODE`: giữ nguyên chữ tiếng Việt có dấu (không biến thành `\uXXXX`).
     *     + `JSON_INVALID_UTF8_SUBSTITUTE`: thay thế ký tự lỗi bảng mã (nếu lỡ có từ file nhị phân/output Git)
     *       bằng ký tự thay thế để `json_encode` không bị thất bại.
     *
     * @param array<string, mixed> $data Dữ liệu cần gửi.
     * @param int $status Mã trạng thái HTTP.
     * @param array<string, string> $headers Các header HTTP bổ sung.
     */
    public static function send(array $data, int $status = 200, array $headers = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($headers as $name => $value) {
            header("{$name}: {$value}");
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
