<?php

declare(strict_types=1);

namespace App\Git;

/*
 * "BIÊN BẢN" SAU MỖI LẦN CHẠY MỘT LỆNH GIT.
 *
 * Khi chạy một chương trình trên máy tính, ta nhận lại 3 thứ:
 *   - stdout   : nội dung chương trình in ra bình thường (kết quả).
 *   - stderr   : nội dung chương trình in ra khi báo lỗi/cảnh báo.
 *   - exitCode : một con số cho biết thành công hay không (0 = thành công, số khác = có lỗi).
 * Class này chỉ gói 3 thứ đó lại với nhau.
 */
final class GitResult
{
    // Lưu lại 3 thông tin trên. "readonly" = chỉ đọc, tạo xong không ai sửa được.
    public function __construct(
        public readonly string $stdout,
        public readonly string $stderr,
        public readonly int $exitCode,
    ) {
    }

    // Lệnh có chạy thành công không? (mã kết thúc bằng 0 nghĩa là thành công)
    public function isSuccess(): bool
    {
        return $this->exitCode === 0;
    }
}
