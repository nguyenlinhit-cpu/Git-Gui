<?php

declare(strict_types=1);

namespace App\Git\Setup;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\Git\WorkingTree\ReadWorkingTreeStatus;
use App\Git\WorkingTree\StageChanges;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Init" (`git init`) — biến một thư mục bình thường trên máy
 *   thành một kho chứa (repository) Git mới tinh (tạo thư mục ẩn `.git` bên trong)
 *   để bắt đầu theo dõi lịch sử thay đổi.
 *   Ngoài ra còn hỗ trợ tùy chọn khởi tạo kèm tự động stage toàn bộ file hiện có
 *   (`runWithAddAll`), giúp người dùng có thể commit ngay lần đầu một cách thuận tiện.
 *   Class nhận `GitRunner` (không nhận `GitRepository`) vì tại thời điểm khởi tạo,
 *   thư mục vẫn CHƯA phải là một repo Git.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/init`) khi người dùng tạo repo mới.
 *   - Gọi tới:
 *       + `GitRunner::isRepository()` và `GitRunner::run()` (chạy `git check-ref-format`,
 *         `git init -q`, `git symbolic-ref HEAD refs/heads/<branch>`).
 *       + `GitRepository::assertRevision()` và tạo đối tượng `new GitRepository(...)`.
 *       + `StageChanges::run()` và `ReadWorkingTreeStatus::run()` (trong `runWithAddAll()`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Kiểm tra thư mục đích tồn tại và KHÔNG nằm lồng bên trong một repo Git khác.
 *   2. Kiểm tra tên nhánh đầu tiên (mặc định `'main'`) có hợp lệ theo quy tắc Git không.
 *   3. Chạy `git init -q` rồi trỏ `HEAD` sang `refs/heads/<initialBranch>` (tương thích cả Git cũ < 2.28).
 *   4. Nếu dùng `runWithAddAll()`, chạy thêm `StageChanges` (`git add -A`) và trả về danh sách
 *      file đã stage (nếu bước add lỗi vẫn giữ repo đã tạo và trả lỗi trong `addError`).
 * =============================================================================
 */
final class InitializeRepository
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ tạo mới repo Git với bộ chạy lệnh `GitRunner`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $runner (GitRunner) - Công cụ thực thi lệnh Git.
     *   - Đầu ra: Đối tượng `InitializeRepository` sẵn sàng gọi `run()` hoặc `runWithAddAll()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$runner` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$runner` để dùng cho mọi lệnh khởi tạo repo.
     */
    public function __construct(private readonly GitRunner $runner)
    {
    }

    /**
     * Chức năng:
     *   Khởi tạo một repo Git mới trong thư mục `$path` với nhánh đầu tiên mang tên `$initialBranch`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $path          (string): Đường dẫn thư mục đã tồn tại trên ổ đĩa.
     *       + $initialBranch (string): Tên nhánh mặc định ban đầu (mặc định `'main'`).
     *   - Đầu ra: (GitRepository) Đối tượng đại diện cho repo vừa được khởi tạo.
     *   - Ngoại lệ: Ném `GitException` nếu thư mục không tồn tại, đã nằm trong repo khác,
     *     tên nhánh sai quy chuẩn hoặc lệnh Git thất bại.
     *
     * Gọi đến đâu:
     *   - Gọi `is_dir()`, `$this->runner->isRepository($path)`, `GitRepository::assertRevision()`.
     *   - Gọi `$this->runner->run(['check-ref-format', '--branch', $initialBranch], $path)`.
     *   - Gọi `$this->runOrFail(['init', '-q'], $path)` và `$this->runOrFail(['symbolic-ref', 'HEAD', ...], $path)`.
     *   - Khởi tạo và trả về `new GitRepository($this->runner, $path)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra thư mục `$path` có tồn tại không và chặn trường hợp tạo repo lồng bên trong một repo cha đã có.
     *   - Bước 2: Kiểm tra `$initialBranch` an toàn (không bắt đầu bằng `-`) và đúng chuẩn đặt tên nhánh của Git qua `git check-ref-format --branch`.
     *   - Bước 3: Chạy `git init -q` để tạo `.git`, rồi dùng `git symbolic-ref HEAD refs/heads/$initialBranch` để đặt nhánh khởi đầu (hoạt động trên cả các bản Git cũ hơn 2.28 không có `init -b`).
     *   - Bước 4: Đóng gói và trả về `new GitRepository($this->runner, $path)`.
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
     * Chức năng:
     *   Khởi tạo repo mới rồi tự động stage toàn bộ file hiện có trong thư mục (`git add -A`,
     *   vẫn tôn trọng `.gitignore`). Nếu bước init thành công mà bước add gặp lỗi thì repo vẫn được
     *   giữ nguyên và lỗi được trả riêng qua `'addError'` để người dùng xử lý tiếp.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $path          (string): Đường dẫn thư mục muốn tạo repo.
     *       + $initialBranch (string): Tên nhánh đầu tiên (mặc định `'main'`).
     *   - Đầu ra: (array) Gồm `'repository'` (`GitRepository`), `'staged'` (`list<string>|null`),
     *     và `'addError'` (`GitException|null`).
     *   - Ngoại lệ: Ném `GitException` nếu bước `init` ban đầu thất bại.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->run($path, $initialBranch)`.
     *   - Gọi `(new StageChanges($repository))->run([], true)` để chạy `git add -A`.
     *   - Gọi `(new ReadWorkingTreeStatus($repository))->run()->toArray()['staged']` để lấy danh sách file đã stage.
     *
     * Cách hoạt động:
     *   - Bước 1: Tạo repo mới bằng `$this->run()`.
     *   - Bước 2: Trong khối `try`, gọi `StageChanges` với cờ `all = true` rồi đọc lại danh sách `staged` từ `ReadWorkingTreeStatus`.
     *   - Bước 3: Nếu gặp `GitException` ở bước add, bắt lại và trả về kèm `repository` đã tạo cùng `addError`.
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
     * Chức năng:
     *   Hàm trợ giúp chạy một lệnh Git trong thư mục `$cwd` và ném `GitException` ngay nếu lệnh thất bại
     *   (tương tự `GitRepository::runOrFail`, dùng khi thư mục chưa trở thành `GitRepository`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $args (list<string>): Danh sách đối số lệnh Git.
     *       + $cwd  (string): Đường dẫn thư mục chạy lệnh.
     *   - Đầu ra: Không trả về giá trị (void); ném `GitException` nếu lệnh có mã thoát khác 0.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->runner->run($args, $cwd)` và `GitResult::isSuccess()`.
     *   - Ném `GitException` khi thất bại.
     *
     * Cách hoạt động:
     *   - Bước 1: Chạy lệnh qua `$this->runner->run()`.
     *   - Bước 2: Kiểm tra `$result->isSuccess()`; nếu sai thì ghép lệnh vào thông báo và ném `GitException`.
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
