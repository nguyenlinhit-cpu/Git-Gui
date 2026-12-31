<?php
/**
 * Làm gì: Giữ tên tệp và loại thay đổi để dựng bảng so sánh.
 */


declare(strict_types=1);

namespace App\Git\Diff;


final class DiffFile
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ tên tệp và loại thay đổi để dựng bảng so sánh.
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

    /**
     * Làm gì: Chuyển đổi đối tượng phần hỗ trợ tương ứng sang mảng khóa-giá trị để nhúng vào JSON (văn bản dữ liệu theo tên và giá trị) đưa ra kết quả giao diện.
     * Cách làm:
     * 1. Đưa ra kết quả mảng kết hợp chứa toàn bộ 6 trường thống kê của tệp.
     */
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
