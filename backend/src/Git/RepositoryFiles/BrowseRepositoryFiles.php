<?php
/**
 * Làm gì: Liệt kê tệp trong kho Git và đọc nội dung tệp được chọn để hiển thị.
 * Dùng đến:
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 */


declare(strict_types=1);

namespace App\Git\RepositoryFiles;

use App\Git\GitException;
use App\Git\GitRepository;


final class BrowseRepositoryFiles
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để liệt kê tệp trong kho Git và đọc nội dung tệp được chọn để hiển thị.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Liệt kê tệp trong kho hoặc đọc một tệp được chọn.
     * Cách làm:
     * 1. Kiểm tra đang đứng tại thư mục gốc của kho Git.
     * 2. Nếu cần danh sách thì đọc các tệp được phép hiển thị.
     * 3. Nếu cần nội dung thì kiểm tra vị trí, loại tệp và dung lượng trước khi đọc.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     */
    public function run(?string $file = null): array
    {
        $this->repository->requireRoot();
        // --literal-pathspecs: coi đường dẫn là nguyên văn; --exclude-standard: tôn trọng file .gitignore.
        $args = ['--literal-pathspecs', 'ls-files', '-z', '--cached', '--others', '--exclude-standard', '--deduplicate'];
        if ($file !== null) {
            $args[] = '--';
            $args[] = GitRepository::assertPath($file, 'Tệp');
        }
        $files = [];
        foreach (explode("\0", $this->repository->runOrFail($args)->stdout) as $path) {
            // Bỏ qua chuỗi rỗng, đường dẫn khác file yêu cầu, hoặc tên file chứa byte lỗi mã hóa UTF-8.
            if ($path === '' || ($file !== null && $file !== $path) || !preg_match('//u', $path)) {
                continue;
            }
            $full = $this->repository->path . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            // So sánh realpath($full) === $full để chặn các symlink trỏ ra ngoài thư mục repo hoặc đường dẫn ".." giả mạo.
            if (realpath($full) !== $full || !is_file($full)) {
                continue;
            }
            if ($file === null) {
                $files[] = $path;
                continue;
            }
            // Đọc tối đa 512 KiB + 1 byte (524.289 byte): nếu vượt 524.288 byte thì biết ngay file quá lớn mà không phải nạp cả file gigabyte vào RAM.
            $code = @file_get_contents($full, false, null, 0, 524289);
            // Chặn file quá 512 KiB, file nhị phân (chứa byte NUL "\0") hoặc file không đúng mã hóa UTF-8.
            if ($code === false || strlen($code) > 524288 || str_contains($code, "\0") || !preg_match('//u', $code)) {
                throw new GitException('Chỉ đọc được tệp văn bản UTF-8 tối đa 512 KiB.');
            }

            return ['code' => $code];
        }
        if ($file !== null) {
            throw new GitException('Tệp không có trong Explorer.');
        }

        return ['files' => $files];
    }
}
