<?php
/**
 * Làm gì: Giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);



namespace App\GitHub;

final class GitHubException extends \RuntimeException
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function __construct(
        string $message,
        public readonly int $status = 400,
    ) {
        parent::__construct($message, $status);
    }
}
