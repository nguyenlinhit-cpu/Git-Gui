<?php

declare(strict_types=1);

namespace App\Git\Diff;

/*
 * TOÀN BỘ KẾT QUẢ CỦA MỘT LẦN SO SÁNH (`git diff`).
 *
 * Giữ 2 thứ:
 *   - raw   : nguyên văn chữ git in ra, để trang web hiển thị (tô xanh dòng thêm, đỏ dòng xoá).
 *   - files : danh sách tóm tắt từng file (DiffFile), để hiện kiểu "3 file, +10 dòng, -2 dòng".
 */
final class DiffResult
{
    /**
     * @param string         $raw   Nguyên văn kết quả git diff.
     * @param list<DiffFile> $files Tóm tắt từng file thay đổi.
     */
    public function __construct(
        public readonly string $raw,
        public readonly array $files,
    ) {
    }

    // Đổi sang dạng danh sách "tên => giá trị" để gửi cho trang web (đổi luôn từng file bên trong).
    public function toArray(): array
    {
        return [
            'raw' => $this->raw,
            'files' => array_map(
                static fn (DiffFile $file): array => $file->toArray(),
                $this->files,
            ),
        ];
    }
}
