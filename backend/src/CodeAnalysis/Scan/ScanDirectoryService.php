<?php
/**
 * Làm gì: Quét tệp và thư mục của dự án, bỏ qua phần không cần đọc và giới hạn dung lượng.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\Scan;

use App\CodeAnalysis\Paths\PathUtils;


final class ScanDirectoryService
{
    public const MAX_FILES = 2000;
    public const MAX_FILE_BYTES = 512 * 1024;

    /**
     * Làm gì: Quét thư mục dự án để chuẩn bị dữ liệu cho sơ đồ mã nguồn.
     * Cách làm:
     * 1. Kiểm tra thư mục được chọn có tồn tại và tìm đúng vị trí trên máy.
     * 2. Đi qua các thư mục con để gom tệp, nội dung và cả thư mục rỗng.
     * 3. Gom kết quả cùng tên dự án và dấu hiệu chạm giới hạn quét.
     *
     * @return array{
     * projectName: string,
     * rootDir: string,
     * files: list<array{path: string, content: string, size: int, isBinary: bool}>,
     * folders: list<string>,
     * truncated: bool
     * }
     */
    public function scan(string $rootDir): array
    {
        if (trim($rootDir) === '') {
            throw new \InvalidArgumentException('Thiếu đường dẫn thư mục để quét');
        }

        $absRoot = realpath($rootDir);
        if ($absRoot === false || !is_dir($absRoot)) {
            throw new \RuntimeException("Không phải thư mục: {$rootDir}");
        }

        $files = [];
        $folders = [];
        $truncated = false;
        $this->walk($absRoot, $absRoot, $files, $folders, $truncated);

        return [
            'projectName' => basename($absRoot),
            'rootDir' => $absRoot,
            'files' => $files,
            'folders' => $folders,
            'truncated' => $truncated,
        ];
    }

    /**
     * Làm gì: Đọc một thư mục con mà không vượt giới hạn của lần quét.
     * Cách làm:
     * 1. Dừng khi đã đủ 2.000 tệp và ghi nhận lần quét chưa lấy hết dữ liệu.
     * 2. Đọc từng mục, bỏ liên kết dẫn ra nơi khác và các thư mục cần bỏ.
     * 3. Đi tiếp vào thư mục con; với tệp, chỉ đọc nội dung nếu không quá lớn.
     * 4. Ghi đường dẫn, kích thước và loại nội dung để phần dựng sơ đồ dùng tiếp.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     *
     * @param list<array{path: string, content: string, size: int, isBinary: bool}> $files
     * @param list<string> $folders
     */
    private function walk(string $absRoot, string $currentDir, array &$files, array &$folders, bool &$truncated): void
    {
        if (count($files) >= self::MAX_FILES) {
            $truncated = true;
            return;
        }

        $entries = @scandir($currentDir);
        if (!is_array($entries)) {
            return;
        }

        $rootPrefix = rtrim($absRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $rootPrefixLen = strlen($rootPrefix);

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (count($files) >= self::MAX_FILES) {
                $truncated = true;
                return;
            }

            $fullPath = $currentDir . DIRECTORY_SEPARATOR . $entry;
            // Bỏ qua liên kết tượng trưng (symlink) để tránh quét vòng lặp vô hạn hoặc đọc nhầm file ngoài dự án
            if (is_link($fullPath)) {
                continue;
            }

            $relPath = str_replace('\\', '/', substr($fullPath, $rootPrefixLen));
            if (is_dir($fullPath)) {
                if (isset(PathUtils::IGNORED_DIRS[$entry])) {
                    continue;
                }
                if ($relPath !== '') {
                    $folders[] = $relPath;
                }
                $this->walk($absRoot, $fullPath, $files, $folders, $truncated);
            } elseif (is_file($fullPath)) {
                $size = @filesize($fullPath);
                if ($size === false) {
                    continue;
                }
                $binary = PathUtils::isBinaryFile($relPath);
                $content = '';
                // Chỉ nạp nội dung text với file không nhị phân và kích thước không vượt quá 512 KB
                if (!$binary && $size <= self::MAX_FILE_BYTES) {
                    $read = @file_get_contents($fullPath);
                    if (is_string($read)) {
                        // Phát hiện thêm file nhị phân không có đuôi chuẩn (chứa byte NULL hoặc không hợp lệ UTF-8)
                        $binary = str_contains($read, "\0") || preg_match('//u', $read) !== 1;
                        if (!$binary) $content = $read;
                    }
                }
                $files[] = [
                    'path' => $relPath,
                    'content' => $content,
                    'size' => $size,
                    'isBinary' => $binary,
                ];
            }
        }
    }
}
