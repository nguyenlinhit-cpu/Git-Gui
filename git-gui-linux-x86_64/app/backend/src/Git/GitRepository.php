<?php

declare(strict_types=1);

namespace App\Git;

/*
 * MỘT "KHO" GIT (repository, gọi tắt là repo) CỤ THỂ.
 *
 * Repo là một thư mục mà git đang theo dõi lịch sử thay đổi (có thư mục ẩn .git bên trong).
 * Đối tượng này nhớ: dùng git nào (runner) + làm việc trong thư mục nào (path).
 * Nhờ vậy các chức năng (status, add, commit, ...) chỉ cần nói "chạy lệnh này", không phải
 * lần nào cũng nhắc lại đường dẫn thư mục.
 *
 * Ngoài ra có 2 hàm kiểm tra dữ liệu người dùng nhập, để chặn dữ liệu nguy hiểm trước khi đưa cho git.
 */
final class GitRepository
{
    /**
     * Tạo đối tượng repo. Kiểm tra ngay: thư mục có tồn tại không, và có phải repo git không.
     * Sai một trong hai thì báo lỗi luôn, để các bước sau không phải lo nữa.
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
     * Chạy một lệnh git bên trong thư mục repo này và trả về "biên bản" kết quả.
     * Lưu ý: lệnh git báo lỗi (vd. sai tên nhánh) KHÔNG làm hàm này báo lỗi; người gọi tự xem kết quả.
     *
     * @param list<string> $args Các phần của lệnh, vd. ['status'] nghĩa là `git status`
     * @throws GitException khi không chạy được lệnh hoặc quá thời gian chờ
     */
    public function run(array $args, ?int $timeout = null): GitResult
    {
        return $this->runner->run($args, $this->path, $timeout);
    }

    /**
     * Giống run(), nhưng "khó tính" hơn: nếu git báo thất bại thì báo lỗi luôn
     * (kèm lời giải thích của git), thay vì trả kết quả về cho người gọi tự kiểm tra.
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

    public function requireRoot(): void
    {
        if ($this->runOrFail(['rev-parse', '--show-prefix'])->stdout !== "\n") {
            throw new GitException('Hãy chọn thư mục gốc của repo.');
        }
    }

    public function requireCommit(string $hash): void
    {
        if (!preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $hash)
            || trim($this->runOrFail(['cat-file', '-t', $hash])->stdout) !== 'commit') {
            throw new GitException('Cần mã hash đầy đủ của một commit.');
        }
    }

    // Kiểm tra một giá trị người dùng nhập (tên file, nội dung commit, ...) trước khi đưa cho git:
    // không được rỗng và không được chứa ký tự NUL (ký tự "vô hình" có thể làm lệnh bị cắt cụt).
    // Hợp lệ thì trả lại chính giá trị đó; không thì báo lỗi, $label là tên hiển thị trong câu báo lỗi.
    public static function assertPath(string $value, string $label): string
    {
        if ($value === '' || str_contains($value, "\0")) {
            throw new GitException("{$label} không được rỗng hoặc chứa ký tự NUL.");
        }

        return $value;
    }

    // Kiểm tra tên một commit/nhánh (vd. "main", "a1b2c3d") người dùng nhập.
    // Ngoài các điều kiện của assertPath, còn không được bắt đầu bằng dấu '-':
    // vì git hiểu chữ bắt đầu bằng '-' là "tùy chọn" (vd. "--delete"), kẻ xấu có thể lợi dụng.
    public static function assertRevision(string $value, string $label = 'Revision'): string
    {
        self::assertPath($value, $label);

        if (str_starts_with($value, '-')) {
            throw new GitException("{$label} không được bắt đầu bằng dấu '-'.");
        }

        return $value;
    }
}
