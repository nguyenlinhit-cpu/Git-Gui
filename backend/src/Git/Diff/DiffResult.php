<?php
/**
 * Làm gì: Gom danh sách tệp và nội dung thay đổi của một lần so sánh.
 * Dùng đến:
 * - backend/src/Git/Diff/DiffFile.php: giữ tên tệp và loại thay đổi để dựng bảng so sánh.
 */


declare(strict_types=1);

namespace App\Git\Diff;


final class DiffResult
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để gom danh sách tệp và nội dung thay đổi của một lần so sánh.
     *
     * @param string         $raw   Nguyên văn kết quả git diff.
     * @param list<DiffFile> $files Tóm tắt từng file thay đổi.
     */
    public function __construct(
        public readonly string $raw,
        public readonly array $files,
    ) {
    }

    /**
     * Làm gì: Chuyển đổi toàn bộ kết quả diff (cả văn bản gốc lẫn danh sách phần hỗ trợ tương ứng bên trong) sang mảng PHP để mã hóa JSON (văn bản dữ liệu theo tên và giá trị) đưa ra kết quả cho giao diện web.
     * Cách làm:
     * 1. Giữ nguyên chuỗi phần hỗ trợ đang dùng dưới khóa 'raw'.
     * 2. Dùng chuyển từng phần hỗ trợ tương ứng sang mảng rồi gắn vào khóa 'danh sách tệp'.
     * Dùng đến:
     * - backend/src/Git/Diff/DiffFile.php: giữ tên tệp và loại thay đổi để dựng bảng so sánh.
     */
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
