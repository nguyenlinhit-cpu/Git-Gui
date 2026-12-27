<?php

declare(strict_types=1);

namespace App\Git;

use App\Shared\ProcessException;
use App\Shared\ProcessRunner;

/*
 * "NGƯỜI CHẠY LỆNH GIT" — nơi DUY NHẤT trong ứng dụng thực sự khởi động chương trình git.
 *
 * Ủy quyền phần chạy tiến trình cho App\Shared\ProcessRunner để dùng chung cơ chế
 * timeout, bypass_shell và đọc pipe/file tạm trên Windows/Linux.
 */
final class GitRunner
{
    private ProcessRunner $processRunner;

    /**
     * @param string $gitPath        Đường dẫn tới chương trình git (do GitLocator tìm ra).
     * @param int    $defaultTimeout Số giây tối đa mỗi lệnh được chạy, nếu không chỉ định riêng.
     */
    public function __construct(
        private string $gitPath,
        private int $defaultTimeout = 30,
        ?ProcessRunner $processRunner = null,
    ) {
        $this->processRunner = $processRunner ?? new ProcessRunner();
    }

    /**
     * @param list<string> $args    Các phần của lệnh, ví dụ ['status', '--porcelain'] = `git status --porcelain`
     * @param string|null  $cwd     Thư mục chạy lệnh (null = thư mục hiện tại của máy chủ)
     * @param int|null     $timeout Số giây tối đa (null = dùng giá trị mặc định)
     * @throws GitException khi không chạy được hoặc quá thời gian chờ
     */
    public function run(array $args, ?string $cwd = null, ?int $timeout = null): GitResult
    {
        try {
            $result = $this->processRunner->run(
                $this->gitPath,
                $args,
                $cwd,
                $timeout ?? $this->defaultTimeout,
                [
                    'LC_ALL' => 'C',
                    'GIT_TERMINAL_PROMPT' => '0',
                ],
                'git',
            );
        } catch (ProcessException $ex) {
            throw new GitException($ex->getMessage(), $ex->exitCode, $ex->stderr, $ex);
        }

        return new GitResult($result->stdout, $result->stderr, $result->exitCode);
    }

    // Kiểm tra một thư mục trên máy có phải là kho git hợp lệ không.
    public function isRepository(string $path): bool
    {
        if (!is_dir($path)) {
            return false;
        }

        $result = $this->run(['rev-parse', '--is-inside-work-tree'], $path);

        return $result->isSuccess() && trim($result->stdout) === 'true';
    }
}
