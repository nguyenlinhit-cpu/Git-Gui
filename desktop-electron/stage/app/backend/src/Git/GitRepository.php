<?php

declare(strict_types=1);

namespace App\Git;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Đại diện cho MỘT "kho chứa" Git (repository, gọi tắt là repo) cụ thể đang mở.
 *   Hãy tưởng tượng repo như một thư mục dự án mà Git đang ghi chép lịch sử (có thư
 *   mục ẩn `.git` bên trong). Đối tượng này đóng gói sẵn 2 thứ: bộ chạy Git (`GitRunner`)
 *   và đường dẫn thư mục dự án (`$path`), giúp mọi tính năng (xem status, diff, commit,
 *   push, blame...) chỉ cần gọi lệnh mà không phải lặp lại đường dẫn hay kiểm tra hợp lệ.
 *   Ngoài ra file còn cung cấp các hàm "gác cổng bảo mật" để kiểm tra tên file, tên nhánh,
 *   mã commit trước khi đưa cho Git thực thi.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được khởi tạo từ tầng Router/Controller khi người dùng chọn một thư mục repo,
 *     sau đó truyền vào tất cả các service trong `backend/src/Git/*` (WorkingTree,
 *     Commit, Diff, History, Blame, Push, Remote, RepositoryFiles, Identity).
 *   - Gọi tới: `GitRunner` (để chạy lệnh Git và kiểm tra `isRepository`), `GitResult`
 *     (trả về kết quả lệnh), và `GitException` (báo lỗi khi kiểm tra thất bại).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Ngay khi khởi tạo (`__construct`), xác minh thư mục tồn tại và đúng là repo Git.
 *   2. Cung cấp `run()` (chạy lệnh và trả kết quả để caller tự xử lý) và `runOrFail()`
 *      (chạy lệnh và ném lỗi ngay nếu Git thất bại).
 *   3. Cung cấp các hàm kiểm tra an toàn: `requireRoot()` (bắt buộc đúng thư mục gốc repo),
 *      `requireCommit()` (bắt buộc đúng mã hash đầy đủ của commit), `assertPath()` và
 *      `assertRevision()` (chặn dữ liệu rỗng, ký tự NUL, hoặc dấu `-` gây tiêm tùy chọn lệnh).
 * =============================================================================
 */
final class GitRepository
{
    /**
     * Chức năng:
     *   Tạo đối tượng đại diện cho một repo Git cụ thể và kiểm tra ngay tính hợp lệ của thư mục.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $runner (GitRunner): Công cụ chạy lệnh Git.
     *       + $path   (string): Đường dẫn tới thư mục repo trên máy.
     *   - Đầu ra: Đối tượng `GitRepository` hợp lệ với hai thuộc tính chỉ đọc `$runner` và `$path`.
     *   - Ngoại lệ: Ném `GitException` nếu thư mục không tồn tại hoặc không thuộc repo Git nào.
     *
     * Gọi đến đâu:
     *   - Gọi `is_dir()` của PHP và `GitRunner::isRepository($path)` (chạy `git rev-parse --is-inside-work-tree`).
     *   - Ném `GitException` nếu kiểm tra không đạt.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `$path` có phải thư mục đang tồn tại trên ổ đĩa không.
     *   - Bước 2: Nhờ `$runner->isRepository($path)` hỏi Git xem thư mục này có nằm trong một repo hợp lệ không.
     *   - Bước 3: Nếu hợp lệ, giữ nguyên đối tượng sẵn sàng cho các lệnh Git tiếp theo.
     */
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
     * Chức năng:
     *   Chạy một lệnh Git bất kỳ bên trong thư mục repo này và trả về "biên bản" kết quả.
     *   Nếu lệnh Git trả về mã lỗi (ví dụ sai tên nhánh), hàm KHÔNG ném ngoại lệ mà để nơi gọi tự xử lý.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $args    (list<string>): Danh sách đối số lệnh, ví dụ `['status']` tương đương `git status`.
     *       + $timeout (int|null): Số giây tối đa cho phép chạy (null = dùng mặc định của GitRunner).
     *   - Đầu ra: (GitResult) Kết quả gồm stdout, stderr và exitCode.
     *   - Ngoại lệ: Ném `GitException` nếu không khởi chạy được tiến trình Git hoặc chạy quá giờ.
     *
     * Gọi đến đâu:
     *   - Ủy quyền trực tiếp sang `GitRunner::run($args, $this->path, $timeout)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Chuyển tiếp danh sách đối số `$args`, đường dẫn `$this->path` và `$timeout` cho `$this->runner->run()`.
     *   - Bước 2: Trả về nguyên vẹn đối tượng `GitResult`.
     *
     * @param list<string> $args Các phần của lệnh, vd. ['status'] nghĩa là `git status`
     * @throws GitException khi không chạy được lệnh hoặc quá thời gian chờ
     */
    public function run(array $args, ?int $timeout = null): GitResult
    {
        return $this->runner->run($args, $this->path, $timeout);
    }

    /**
     * Chức năng:
     *   Chạy một lệnh Git theo chế độ "nghiêm khắc": nếu Git báo thất bại (exitCode khác 0)
     *   thì lập tức ném lỗi kèm nguyên nhân, thay vì để nơi gọi phải tự kiểm tra `isSuccess()`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $args    (list<string>): Danh sách đối số lệnh Git.
     *       + $timeout (int|null): Giới hạn thời gian chạy (giây), có thể để null.
     *   - Đầu ra: (GitResult) Kết quả thành công của lệnh Git.
     *   - Ngoại lệ: Ném `GitException` chứa câu lệnh bị lỗi, mã thoát và nội dung stderr.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->run($args, $timeout)` và `GitResult::isSuccess()`.
     *   - Ném `GitException` khi thất bại.
     *
     * Cách hoạt động:
     *   - Bước 1: Chạy lệnh thông qua `$this->run()`.
     *   - Bước 2: Kiểm tra `$result->isSuccess()`. Nếu sai, ghép chuỗi lệnh vào thông báo lỗi và ném `GitException`.
     *   - Bước 3: Nếu thành công, trả về `$result`.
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

    /**
     * Chức năng:
     *   Bắt buộc thư mục đang mở phải là THƯ MỤC GỐC của repo Git (chứ không phải thư mục con
     *   nằm sâu bên trong). Dùng trước các thao tác nhạy cảm trên toàn repo (như khôi phục file hay xem cây file).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: Không trả về giá trị (void); nếu không phải thư mục gốc sẽ ném `GitException`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->runOrFail(['rev-parse', '--show-prefix'])` (chạy `git rev-parse --show-prefix`).
     *   - Ném `GitException` nếu đang đứng ở thư mục con.
     *
     * Cách hoạt động:
     *   - Bước 1: Chạy `git rev-parse --show-prefix` — lệnh này in ra đường dẫn tương đối từ gốc repo
     *     tới thư mục hiện tại (nếu đang đứng đúng ở gốc repo thì Git chỉ in duy nhất một dòng trống `"\n"`).
     *   - Bước 2: Nếu kết quả khác `"\n"`, nghĩa là đang đứng ở thư mục con -> ném `GitException` yêu cầu chọn thư mục gốc.
     */
    public function requireRoot(): void
    {
        if ($this->runOrFail(['rev-parse', '--show-prefix'])->stdout !== "\n") {
            throw new GitException('Hãy chọn thư mục gốc của repo.');
        }
    }

    /**
     * Chức năng:
     *   Xác nhận một chuỗi mã hash có đúng là mã hash ĐẦY ĐỦ (40 ký tự SHA-1 hoặc 64 ký tự SHA-256)
     *   của một commit thật sự đang tồn tại trong repo hay không.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $hash (string) - Chuỗi mã commit cần kiểm tra.
     *   - Đầu ra: Không trả về giá trị (void); nếu sai định dạng hoặc không phải commit thật sẽ ném `GitException`.
     *
     * Gọi đến đâu:
     *   - Dùng `preg_match()` của PHP để kiểm tra định dạng mã hex 40 hoặc 64 ký tự.
     *   - Gọi `$this->runOrFail(['cat-file', '-t', $hash])` (chạy `git cat-file -t <hash>`) để hỏi Git loại đối tượng.
     *   - Ném `GitException` khi không hợp lệ.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `$hash` chỉ gồm đúng 40 ký tự (SHA-1) hoặc 64 ký tự (SHA-256) hệ thập lục phân (`0-9`, `a-f`).
     *   - Bước 2: Nhờ lệnh `git cat-file -t` kiểm tra xem đối tượng tương ứng trong kho Git có đúng kiểu `'commit'`
     *     (tránh trường hợp người dùng truyền mã hash của file blob hoặc thư mục tree).
     *   - Bước 3: Nếu một trong hai điều kiện không đạt, ném `GitException`.
     */
    public function requireCommit(string $hash): void
    {
        // Chấp nhận cả SHA-1 (40 ký tự) lẫn SHA-256 (64 ký tự) và xác nhận đối tượng trong Git đúng kiểu "commit".
        if (!preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $hash)
            || trim($this->runOrFail(['cat-file', '-t', $hash])->stdout) !== 'commit') {
            throw new GitException('Cần mã hash đầy đủ của một commit.');
        }
    }

    /**
     * Chức năng:
     *   Kiểm tra an toàn một giá trị chuỗi đầu vào (tên file, đường dẫn, nội dung...) trước khi truyền
     *   cho lệnh Git: đảm bảo không bị rỗng và không chứa ký tự NUL (`\0`) gây cắt cụt chuỗi lệnh.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $value (string): Giá trị người dùng nhập cần kiểm tra.
     *       + $label (string): Tên tiếng Việt của trường dữ liệu (dùng để ghép vào câu báo lỗi).
     *   - Đầu ra: (string) Trả lại chính `$value` nếu hợp lệ.
     *   - Ngoại lệ: Ném `GitException` nếu chuỗi rỗng hoặc có ký tự NUL.
     *
     * Gọi đến đâu:
     *   - Dùng `str_contains()` của PHP và ném `GitException` khi sai.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `$value === ''` hoặc có chứa ký tự điều khiển `"\0"`.
     *   - Bước 2: Nếu vi phạm thì ném `GitException` kèm tên trường `$label`; ngược lại trả về `$value`.
     */
    public static function assertPath(string $value, string $label): string
    {
        if ($value === '' || str_contains($value, "\0")) {
            throw new GitException("{$label} không được rỗng hoặc chứa ký tự NUL.");
        }

        return $value;
    }

    /**
     * Chức năng:
     *   Kiểm tra an toàn tên một mốc lịch sử / nhánh / mã commit (revision, ví dụ `"main"`, `"HEAD~1"`,
     *   `"a1b2c3d"`) nhằm chống lỗ hổng tiêm tham số (option injection) vào lệnh Git.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $value (string): Tên nhánh, tag hoặc mã commit cần kiểm tra.
     *       + $label (string): Tên trường dùng trong thông báo lỗi (mặc định `'Revision'`).
     *   - Đầu ra: (string) Chính `$value` nếu hợp lệ.
     *   - Ngoại lệ: Ném `GitException` nếu rỗng, chứa ký tự NUL hoặc bắt đầu bằng dấu `'-'`.
     *
     * Gọi đến đâu:
     *   - Gọi `self::assertPath($value, $label)` để kiểm tra điều kiện cơ bản.
     *   - Dùng `str_starts_with()` và ném `GitException` nếu bắt đầu bằng dấu `'-'`.
     *
     * Cách hoạt động:
     *   - Bước 1: Gọi `assertPath()` để chặn chuỗi rỗng và ký tự NUL.
     *   - Bước 2: Kiểm tra nếu bắt đầu bằng dấu `'-'` (ví dụ `--delete` hay `--upload-pack=...`)
     *     thì chặn ngay vì Git sẽ hiểu nhầm đó là cờ tùy chọn lệnh chứ không phải tên nhánh/commit.
     *   - Bước 3: Hợp lệ thì trả về `$value`.
     */
    public static function assertRevision(string $value, string $label = 'Revision'): string
    {
        self::assertPath($value, $label);

        if (str_starts_with($value, '-')) {
            throw new GitException("{$label} không được bắt đầu bằng dấu '-'.");
        }

        return $value;
    }
}
