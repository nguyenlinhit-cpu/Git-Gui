<?php

declare(strict_types=1);

namespace App\Git\Diff;

/*
 * TÓM TẮT THAY ĐỔI CỦA MỘT FILE (một phần trong kết quả `git diff`).
 *
 * "Diff" = so sánh trước/sau, cho biết dòng nào được thêm, dòng nào bị xoá.
 * Mỗi DiffFile cho biết: file nào, thêm bao nhiêu dòng, xoá bao nhiêu dòng, và các "đoạn" thay đổi.
 */
final class DiffFile
{
    /**
     * @param string      $path      Tên file để hiển thị.
     * @param string|null $oldPath   Tên file TRƯỚC khi đổi (null = file mới tạo).
     * @param string|null $newPath   Tên file SAU khi đổi (null = file đã bị xoá).
     * @param int         $additions Số dòng được thêm.
     * @param int         $deletions Số dòng bị xoá.
     * @param list<array{header: string, oldStart: int, oldLines: int, newStart: int, newLines: int}> $hunks
     *        Các "đoạn" thay đổi (hunk): mỗi đoạn là một cụm dòng liền nhau bị sửa,
     *        kèm vị trí bắt đầu và số dòng ở bản cũ (old...) và bản mới (new...).
     */
    public function __construct(
        public readonly string $path,
        public readonly ?string $oldPath,
        public readonly ?string $newPath,
        public readonly int $additions,
        public readonly int $deletions,
        public readonly array $hunks,
    ) {
    }

    // Đổi sang dạng danh sách "tên => giá trị" để gửi cho trang web.
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'oldPath' => $this->oldPath,
            'newPath' => $this->newPath,
            'additions' => $this->additions,
            'deletions' => $this->deletions,
            'hunks' => $this->hunks,
        ];
    }
}
