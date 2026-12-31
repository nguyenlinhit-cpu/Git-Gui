<?php

declare(strict_types=1);

namespace App\Git\Setup;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\Git\WorkingTree\ReadWorkingTreeStatus;
use App\Git\WorkingTree\StageChanges;

/*
 * CHỨC NĂNG "INIT" (`git init`): biến một thư mục bình thường thành repo git.
 *
 * Sau khi init, git tạo thư mục ẩn .git bên trong và bắt đầu có thể theo dõi lịch sử thay đổi.
 * Nhận GitRunner + đường dẫn (không nhận GitRepository) vì lúc này thư mục CHƯA phải repo.
 */
final class InitializeRepository
{
    // Nhận "người chạy lệnh git".
    public function __construct(private readonly GitRunner $runner)
    {
    }

    /**
     * Tạo repo mới trong thư mục $path, với nhánh đầu tiên tên là $initialBranch (mặc định "main").
     *
     * Các bước:
     *   1. Thư mục phải tồn tại.
     *   2. Thư mục KHÔNG được nằm sẵn trong một repo khác (tránh repo lồng trong repo, gây rối).
     *   3. Tên nhánh phải hợp lệ theo luật của git (hỏi chính git để kiểm tra).
     *   4. Chạy `git init`, rồi đặt tên nhánh đầu tiên.
     *   5. Trả về đối tượng repo vừa tạo.
     *
     * @throws GitException khi thư mục không tồn tại, đã nằm trong repo, hoặc tên nhánh không hợp lệ
     */
    public function run(string $path, string $initialBranch = 'main'): GitRepository
    {
        if (!is_dir($path)) {
            throw new GitException("Thư mục không tồn tại: {$path}");
        }

        // Chặn tạo repo lồng trong repo khác (kể cả khi $path là thư mục con của repo).
        if ($this->runner->isRepository($path)) {
            throw new GitException("Thư mục đã nằm trong một repo git: {$path}");
        }

        GitRepository::assertRevision($initialBranch, 'Tên nhánh');
        $check = $this->runner->run(['check-ref-format', '--branch', $initialBranch], $path);
        if (!$check->isSuccess()) {
            throw new GitException("Tên nhánh không hợp lệ: {$initialBranch}", $check->exitCode, $check->stderr);
        }

        $this->runOrFail(['init', '-q'], $path);
        // Đặt nhánh đầu tiên bằng symbolic-ref thay vì `init -b`, để chạy được cả với git < 2.28.
        $this->runOrFail(['symbolic-ref', 'HEAD', 'refs/heads/' . $initialBranch], $path);

        return new GitRepository($this->runner, $path);
    }

    /**
     * Tạo repo rồi chạy luôn `git add .` (stage mọi file, tôn trọng .gitignore).
     * Nếu bước add lỗi thì repo vẫn giữ nguyên, lỗi được trả về trong addError để người dùng thử lại.
     *
     * @return array{repository: GitRepository, staged: ?list<string>, addError: ?GitException}
     * @throws GitException khi bước init thất bại
     */
    public function runWithAddAll(string $path, string $initialBranch = 'main'): array
    {
        $repository = $this->run($path, $initialBranch);

        try {
            (new StageChanges($repository))->run([], true);
            $staged = (new ReadWorkingTreeStatus($repository))->run()->toArray()['staged'];

            return ['repository' => $repository, 'staged' => $staged, 'addError' => null];
        } catch (GitException $ex) {
            return ['repository' => $repository, 'staged' => null, 'addError' => $ex];
        }
    }

    /**
     * Chạy lệnh git trong thư mục $cwd; git báo thất bại thì báo lỗi kèm lời giải thích của git.
     * (Giống GitRepository::runOrFail, nhưng dùng được cho thư mục chưa phải repo.)
     *
     * @param list<string> $args
     */
    private function runOrFail(array $args, string $cwd): void
    {
        $result = $this->runner->run($args, $cwd);
        if (!$result->isSuccess()) {
            throw new GitException(
                'Lệnh git thất bại: git ' . implode(' ', $args),
                $result->exitCode,
                $result->stderr,
            );
        }
    }
}
