<?php
/**
 * Làm gì: Tạo kho Git tại thư mục người dùng chọn và có thể chọn sẵn toàn bộ tệp.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/WorkingTree/StageChanges.php: đưa những thay đổi được chọn vào danh sách chuẩn bị tạo bản lưu Git.
 * - backend/src/Git/WorkingTree/ReadWorkingTreeStatus.php: đọc các tệp mới, tệp thay đổi và tệp đang có xung đột trong kho Git.
 * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
 */


declare(strict_types=1);

namespace App\Git\Setup;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\Git\WorkingTree\ReadWorkingTreeStatus;
use App\Git\WorkingTree\StageChanges;


final class InitializeRepository
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo kho Git tại thư mục người dùng chọn và có thể chọn sẵn toàn bộ tệp.
     */
    public function __construct(private readonly GitRunner $runner)
    {
    }

    /**
     * Làm gì: Tạo kho Git mới trong thư mục đã chọn.
     * Cách làm:
     * 1. Kiểm tra thư mục tồn tại, chưa nằm trong kho Git và tên nhánh hợp lệ.
     * 2. Tạo kho rồi đặt nhánh khởi đầu bằng cách tương thích với các bản Git cũ.
     * 3. Mở đối tượng làm việc với kho vừa tạo.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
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
     * Làm gì: Chuẩn bị kho mới rồi tự động stage toàn bộ tệp hiện có trong thư mục (git add -A, vẫn tôn trọng.gitignore).
     * Cách làm:
     * 1. Tạo kho mới bằng phần hỗ trợ đang.
     * 2. Trong khối try, gọi phần hỗ trợ tương ứng với cờ all = đúng rồi đọc lại danh sách staged từ phần hỗ trợ tương ứng.
     * 3. Nếu gặp phần hỗ trợ tương ứng ở bước add, bắt lại và đưa ra kết quả kèm kho đã tạo cùng thông tin cần.
     * Dùng đến:
     * - backend/src/Git/WorkingTree/StageChanges.php: đưa những thay đổi được chọn vào danh sách chuẩn bị tạo bản lưu Git.
     * - backend/src/Git/WorkingTree/ReadWorkingTreeStatus.php: đọc các tệp mới, tệp thay đổi và tệp đang có xung đột trong kho Git.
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
     * Làm gì: Chạy lệnh Git lúc thư mục chưa có kho và báo lỗi nếu lệnh thất bại.
     * Cách làm:
     * 1. Chạy lệnh trong thư mục được chỉ định.
     * 2. Kiểm tra kết quả và đính kèm nội dung lỗi khi lệnh không thành công.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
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
