<?php

declare(strict_types=1);

namespace App\Http;

/*
 * "PHIẾU BÁO LỖI" KHI YÊU CẦU TỪ TRÌNH DUYỆT KHÔNG HỢP LỆ
 * (gọi sai cách, thiếu/sai tham số, bị chặn vì lý do an toàn, ...).
 *
 * Kèm theo "mã trạng thái HTTP" — con số chuẩn để trình duyệt biết loại lỗi, ví dụ:
 *   400 = yêu cầu sai, 403 = bị cấm, 405 = sai cách gọi (GET/POST), 413 = dữ liệu quá lớn,
 *   415 = sai định dạng dữ liệu. router.php bắt phiếu này và gửi lỗi về trang web.
 */
final class HttpException extends \RuntimeException
{
    /**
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
