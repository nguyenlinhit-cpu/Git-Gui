<?php
/**
 * Làm gì: Gửi kết quả hoặc lỗi cho giao diện dưới dạng JSON (văn bản dữ liệu có cấu trúc).
 */


declare(strict_types=1);

namespace App\Http;


final class JsonResponse
{
    /**
     * Làm gì: Gửi dữ liệu và mã kết quả cho giao diện.
     * Cách làm:
     * 1. Đặt mã thành công hoặc lỗi và những thông tin phản hồi cần thiết.
     * 2. Đổi dữ liệu thành văn bản JSON (dạng ghi tên và giá trị), giữ chữ có dấu.
     * 3. Thay ký tự lỗi bằng ký tự hiển thị được để phản hồi không bị hỏng.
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
