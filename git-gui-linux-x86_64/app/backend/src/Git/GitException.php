<?php
/**
 * Làm gì: Giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 */


declare(strict_types=1);

namespace App\Git;


class GitException extends \RuntimeException
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     */
    public function __construct(
        string $message,
        public readonly ?int $exitCode = null,
        public readonly string $stderr = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
