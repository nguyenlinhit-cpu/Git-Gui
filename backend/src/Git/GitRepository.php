<?php

declare(strict_types=1);

namespace App\Git;

// Đại diện cho một repo git với thư mục làm việc cố định.
// Mọi service (status/add/commit/...) đều nhận đối tượng này thay vì tự truyền cwd.
final class GitRepository
{
    public function __construct(
        public readonly GitRunner $runner,
        public readonly string $path,
    ) {
        if (!is_dir($path)) {
            throw new GitException("Thư mục làm việc không tồn tại: {$path}");
        }

        if (!$runner->isRepository($path)) {
            throw new GitException("Thư mục không phải repo git: {$path}");
        }
    }

    /**
     * @param list<string> $args
     * @throws GitException khi không chạy được lệnh hoặc quá thời gian chờ
     */
    public function run(array $args, ?int $timeout = null): GitResult
    {
        return $this->runner->run($args, $this->path, $timeout);
    }

    /**
     * Chạy lệnh và biến exit code khác 0 thành GitException có kèm stderr.
     *
     * @param list<string> $args
     * @throws GitException
     */
    public function runOrFail(array $args, ?int $timeout = null): GitResult
    {
        $result = $this->run($args, $timeout);
        if (!$result->isSuccess()) {
            throw new GitException(
                'Lệnh git thất bại: git ' . implode(' ', $args),
                $result->exitCode,
                $result->stderr,
            );
        }

        return $result;
    }

    // Chặn ký tự NUL và chuỗi rỗng trước khi đưa vào argv.
    public static function assertPath(string $value, string $label): string
    {
        if ($value === '' || str_contains($value, "\0")) {
            throw new GitException("{$label} không được rỗng hoặc chứa ký tự NUL.");
        }

        return $value;
    }

    // Revision/refname không được bắt đầu bằng '-' để tránh bị hiểu là option.
    public static function assertRevision(string $value, string $label = 'Revision'): string
    {
        self::assertPath($value, $label);

        if (str_starts_with($value, '-')) {
            throw new GitException("{$label} không được bắt đầu bằng dấu '-'.");
        }

        return $value;
    }
}
