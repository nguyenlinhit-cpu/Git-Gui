<?php

declare(strict_types=1);

namespace App\Git\Blame;

/*
 * THÔNG TIN "AI VIẾT DÒNG NÀY" CHO MỘT DÒNG CỦA FILE (kết quả của `git blame`).
 *
 * "Blame" (truy nguồn gốc) cho biết mỗi dòng trong file được viết/sửa lần cuối bởi ai, lúc nào,
 * trong commit nào. Mỗi đối tượng BlameLine ứng với đúng một dòng.
 *
 * (Thư mục Dto = "Data Transfer Object": các class chỉ để CHỨA dữ liệu, không làm việc gì khác.)
 */
final class BlameLine
{
    /**
     * @param string $hash         Mã định danh của commit đã viết dòng này (chuỗi 40 ký tự).
     * @param int    $originalLine Số thứ tự dòng tại thời điểm commit đó.
     * @param int    $finalLine    Số thứ tự dòng trong file hiện tại.
     * @param string $author       Tên người viết.
     * @param string $email        Email người viết.
     * @param int    $authorTime   Thời điểm viết (số giây tính từ 1/1/1970).
     * @param string $summary      Dòng tiêu đề của commit.
     * @param string $content      Nội dung của chính dòng đó.
     * @param bool   $boundary     true = commit này là commit đầu tiên/giới hạn, không truy ngược thêm được.
     */
    public function __construct(
        public readonly string $hash,
        public readonly int $originalLine,
        public readonly int $finalLine,
        public readonly string $author,
        public readonly string $email,
        public readonly int $authorTime,
        public readonly string $summary,
        public readonly string $content,
        public readonly bool $boundary,
    ) {
    }

    // Đổi sang dạng danh sách "tên => giá trị" để gửi cho trang web.
    // Thêm sẵn mã commit rút gọn (7 ký tự đầu) và ngày giờ dạng chữ dễ đọc.
    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'shortHash' => substr($this->hash, 0, 7),
            'originalLine' => $this->originalLine,
            'finalLine' => $this->finalLine,
            'author' => $this->author,
            'email' => $this->email,
            'authorTime' => $this->authorTime,
            'authorDate' => gmdate('c', $this->authorTime),
            'summary' => $this->summary,
            'content' => $this->content,
            'boundary' => $this->boundary,
        ];
    }
}
