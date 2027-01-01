<?php
/**
 * Làm gì: Lưu nội dung người dùng chỉnh sửa vào tệp hợp lệ trong kho Git đang mở.
 * Dùng đến:
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 */


declare(strict_types=1);

namespace App\Git\RepositoryFiles;

use App\Git\GitException;
use App\Git\GitRepository;


final class SaveRepositoryFile
{
    public const MAX_BYTES = 524288;

    /**
     * Làm gì: Ghi nhớ kho Git chứa tệp người dùng sẽ chỉnh sửa.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Lưu nội dung mới vào đúng tệp được phép chỉnh sửa.
     * Cách làm:
     * 1. Kiểm tra tệp nằm trong kho và nội dung là văn bản hợp lệ, không quá 512 KiB.
     * 2. Đối chiếu với danh sách tệp Git và từ chối liên kết dẫn sang nơi khác.
     * 3. Kiểm tra quyền ghi, khóa tệp trong lúc lưu và báo lỗi nếu không ghi đủ nội dung.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     *
     * @return array{file: string, bytes: int}
     */
    public function run(string $file, string $content): array
    {
        $this->repository->requireRoot();
        $target = GitRepository::assertPath($file, 'Tệp');

        $segments = explode('/', str_replace('\\', '/', $target));
        if (
            str_starts_with($target, '/')
            || str_starts_with($target, '\\')
            || preg_match('/\A[a-zA-Z]:/', $target) === 1
            || in_array('..', $segments, true)
            || in_array('.', $segments, true)
        ) {
            throw new GitException('Đường dẫn tệp không hợp lệ hoặc nằm ngoài repo.');
        }

        if (strlen($content) > self::MAX_BYTES || str_contains($content, "\0") || !preg_match('//u', $content)) {
            throw new GitException('Chỉ lưu được tệp văn bản UTF-8 tối đa 512 KiB.');
        }

        $args = ['--literal-pathspecs', 'ls-files', '-z', '--cached', '--others', '--exclude-standard', '--deduplicate', '--', $target];
        $matchedPath = null;
        foreach (explode("\0", $this->repository->runOrFail($args)->stdout) as $path) {
            if ($path === '' || $path !== $target || !preg_match('//u', $path)) {
                continue;
            }
            $matchedPath = $path;
            break;
        }

        if ($matchedPath === null) {
            throw new GitException('Tệp không có trong Explorer.');
        }

        $full = $this->repository->path . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $matchedPath);
        if (is_link($full) || realpath($full) !== $full || !is_file($full)) {
            throw new GitException('Tệp không hợp lệ hoặc không thể chỉnh sửa.');
        }

        if (!is_writable($full)) {
            throw new GitException('Không có quyền ghi vào tệp này.');
        }

        $written = @file_put_contents($full, $content, LOCK_EX);
        if ($written === false || $written !== strlen($content)) {
            throw new GitException('Không ghi được nội dung vào tệp.');
        }

        return [
            'file' => $matchedPath,
            'bytes' => $written,
        ];
    }
}
