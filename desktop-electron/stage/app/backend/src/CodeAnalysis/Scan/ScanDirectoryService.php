<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "máy quét thư mục ổ cứng" cho tính năng phân tích mã nguồn.
 * Khi người dùng chọn một kho lưu trữ Git (repository) hoặc thư mục bất kỳ trên
 * máy tính để vẽ sơ đồ kiến trúc, file này sẽ duyệt đệ quy toàn bộ thư mục đó
 * để thu thập danh sách file, nội dung văn bản của file và cả các thư mục rỗng,
 * đồng thời áp dụng các ngưỡng an toàn (tối đa 2.000 file, không đọc nội dung
 * file lớn hơn 512 KB, bỏ qua liên kết tượng trưng symlink, bỏ qua `.git` /
 * `node_modules` / `vendor`...) để máy không bị treo hay tràn bộ nhớ.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: API / Controller phân tích thư mục cục bộ, sau đó truyền kết
 *   quả `files`, `projectName`, `folders` sang `AnalyzeCodebaseService::analyze()`.
 * - Gọi tới:
 *   + `PathUtils::IGNORED_DIRS`: Danh sách thư mục bỏ qua khi quét.
 *   + `PathUtils::isBinaryFile()`: Kiểm tra nhanh file nhị phân theo đuôi mở rộng.
 *   + Các hàm hệ thống tệp của PHP: `realpath()`, `is_dir()`, `scandir()`, `is_link()`,
 *     `is_file()`, `filesize()`, `file_get_contents()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: `scan()` kiểm tra đường dẫn đầu vào hợp lệ và chuyển thành đường dẫn tuyệt đối (`realpath`).
 * Bước 2: `walk()` đệ quy đi qua từng thư mục con, bỏ qua symlink và thư mục rác (`IGNORED_DIRS`), dừng sớm và bật cờ `truncated` nếu chạm giới hạn 2.000 file.
 * Bước 3: Với mỗi file thường, kiểm tra kích thước & loại file nhị phân (cả theo đuôi file lẫn kiểm tra byte null `\0` / UTF-8 hợp lệ) trước khi lưu nội dung text.
 * Bước 4: Trả về mảng chứa tên dự án, đường dẫn gốc, danh sách file, danh sách thư mục và cờ `truncated`.
 * ============================================================================
 */

namespace App\CodeAnalysis\Scan;

use App\CodeAnalysis\Paths\PathUtils;

// Recursively scans a local project directory into files and folder paths (preserving exact structure).
final class ScanDirectoryService
{
    public const MAX_FILES = 2000;
    public const MAX_FILE_BYTES = 512 * 1024;

    /**
     * Chức năng: Quét toàn bộ một thư mục dự án trên ổ cứng và trả về cấu trúc file + thư mục sẵn sàng đưa vào `AnalyzeCodebaseService`.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $rootDir (đường dẫn tới thư mục dự án cần quét).
     * - Đầu ra: Mảng gồm `projectName`, `rootDir` (đường dẫn tuyệt đối), `files`, `folders` và `truncated` (`true` nếu dự án vượt quá giới hạn 2.000 file).
     *   Ném `InvalidArgumentException` nếu đường dẫn rỗng, hoặc `RuntimeException` nếu thư mục không tồn tại.
     * Gọi đến đâu: Hàm PHP `realpath()`, `is_dir()`, `basename()`, và `$this->walk()`.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$rootDir` không rỗng; dùng `realpath()` lấy đường dẫn tuyệt đối và xác minh đúng là thư mục.
     * - Bước 2: Khởi tạo mảng `$files`, `$folders`, cờ `$truncated = false` rồi gọi đệ quy `$this->walk()`.
     * - Bước 3: Trả về kết quả đóng gói kèm tên thư mục gốc làm `projectName`.
     *
     * @return array{
     *     projectName: string,
     *     rootDir: string,
     *     files: list<array{path: string, content: string, size: int, isBinary: bool}>,
     *     folders: list<string>,
     *     truncated: bool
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
     * Chức năng: Duyệt đệ quy một thư mục con trên đĩa, ghi nhận mọi thư mục con hợp lệ và đọc các file mã nguồn (trong giới hạn số lượng và dung lượng an toàn).
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $absRoot: Đường dẫn tuyệt đối của thư mục gốc dự án (dùng để cắt ra đường dẫn tương đối).
     *   + $currentDir: Thư mục hiện tại đang duyệt.
     *   + &$files, &$folders, &$truncated: Các biến gom kết quả truyền tham chiếu xuyên suốt quá trình đệ quy.
     * - Đầu ra: Không trả về giá trị; ghi kết quả trực tiếp vào `$files`, `$folders` và `$truncated`.
     * Gọi đến đâu: `scandir()`, `is_link()`, `is_dir()`, `is_file()`, `filesize()`, `file_get_contents()`, `PathUtils::IGNORED_DIRS`, `PathUtils::isBinaryFile()`, và chính `$this->walk()` (đệ quy).
     * Cách hoạt động:
     * - Bước 1: Kiểm tra ngay giới hạn `MAX_FILES` (2.000 file); nếu đã chạm ngưỡng thì bật `$truncated = true` và dừng.
     * - Bước 2: Đọc danh sách mục trong `$currentDir` bằng `@scandir()`; bỏ qua `.` và `..`, bỏ qua symlink (`is_link()`) để tránh vòng lặp vô hạn hoặc thoát ra ngoài thư mục dự án.
     * - Bước 3: Tính đường dẫn tương đối chuẩn `/` bằng cách cắt bỏ tiền tố `$absRoot`.
     * - Bước 4:
     *   + Nếu là thư mục con: bỏ qua nếu tên nằm trong `PathUtils::IGNORED_DIRS`, còn lại lưu vào `$folders` và đệ quy `walk()`.
     *   + Nếu là file thường: đọc kích thước; chỉ đọc nội dung nếu không phải đuôi nhị phân và dung lượng <= `MAX_FILE_BYTES` (512 KB). Khi đọc xong kiểm tra thêm byte null `\0` hoặc không phải UTF-8 hợp lệ để xác định chính xác file nhị phân ẩn, rồi lưu vào `$files`.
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
