<?php

declare(strict_types=1);

namespace App\Git;

/*
 * "PHIẾU BÁO LỖI" KHI LÀM VIỆC VỚI GIT.
 *
 * Khi có gì sai (không tìm thấy git, lệnh git thất bại, chạy quá lâu, dữ liệu nhập không hợp lệ...),
 * code sẽ "ném" (throw) phiếu này ra. Phiếu bay ngược lên tới router.php, nơi nó được bắt lại
 * và đổi thành thông báo lỗi gửi cho trang web.
 */
class GitException extends \RuntimeException
{
    /**
     * Tạo phiếu báo lỗi.
     *
     * @param string $message   Câu báo lỗi dễ hiểu cho người dùng (tiếng Việt).
     * @param int|null $exitCode Mã kết thúc của git (0 = thành công, khác 0 = lỗi), nếu có.
     * @param string $stderr     Lời giải thích gốc mà git in ra (thường bằng tiếng Anh), để xem chi tiết.
     * @param \Throwable|null $previous Lỗi gốc gây ra lỗi này (nếu có), giữ lại để dò lỗi.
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
