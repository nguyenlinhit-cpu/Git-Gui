<?php

declare(strict_types=1);

namespace App\Http;

/*
 * GỬI CÂU TRẢ LỜI VỀ CHO TRÌNH DUYỆT, dạng JSON.
 *
 * JSON là định dạng văn bản có cấu trúc, ví dụ: {"ok": true, "status": {...}}.
 * Trang web (app.js) đọc JSON này để hiển thị.
 */
final class JsonResponse
{
    /**
     * Gửi dữ liệu đi.
     * Các bước: đặt mã trạng thái (200 = thành công) -> báo "đây là JSON, mã hoá UTF-8"
     * -> thêm các header phụ (nếu có) -> in dữ liệu dạng JSON, giữ nguyên chữ tiếng Việt có dấu.
     *
     * @param array<string, mixed> $data Dữ liệu cần gửi.
     * @param int $status Mã trạng thái HTTP.
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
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
