<?php

declare(strict_types=1);

namespace App\Git\RepositoryFiles;

use App\Git\GitException;
use App\Git\GitRepository;

/**
 * Lưu nội dung văn bản UTF-8 đã chỉnh sửa vào một tệp hiện có trong phạm vi Explorer của repo Git.
 */
final class SaveRepositoryFile
{
    public const MAX_BYTES = 524288;

    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Xác thực đường dẫn nằm trong Explorer, không phải symlink, nội dung là UTF-8 không chứa NUL
     * và không vượt quá 512 KiB trước khi ghi xuống đĩa.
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
