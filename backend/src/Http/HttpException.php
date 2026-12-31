<?php
/**
 * Làm gì: Giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 */


declare(strict_types=1);

namespace App\Http;


final class HttpException extends \RuntimeException
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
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
