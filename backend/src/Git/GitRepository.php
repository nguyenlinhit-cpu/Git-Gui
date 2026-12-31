<?php
/**
 * Làm gì: Chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
 */


declare(strict_types=1);

namespace App\Git;


final class GitRepository
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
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
     * Làm gì: Chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi.
     *
     * @param list<string> $args Các phần của lệnh, vd. ['status'] nghĩa là `git status`
     * @throws GitException khi không chạy được lệnh hoặc quá thời gian chờ
     */
    public function run(array $args, ?int $timeout = null): GitResult
    {
        return $this->runner->run($args, $this->path, $timeout);
    }

    /**
     * Làm gì: Chạy một lệnh Git theo chế độ "nghiêm khắc": nếu Git báo thất bại (mã kết thúc khác 0) thì lập tức ném lỗi kèm nguyên nhân, thay vì để nơi gọi phải tự kiểm tra.
     * Cách làm:
     * 1. Chạy lệnh thông qua phần hỗ trợ đang.
     * 2. Kiểm tra result->. Nếu sai, ghép chuỗi lệnh vào thông báo lỗi và ném phần hỗ trợ tương ứng.
     * 3. Nếu thành công, đưa ra kết quả result.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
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
     * Làm gì: Bắt buộc thư mục đang mở phải là THƯ MỤC GỐC của kho Git (chứ không phải thư mục con nằm sâu bên trong).
     */
    public function requireRoot(): void
    {
        if ($this->runOrFail(['rev-parse', '--show-prefix'])->stdout !== "\n") {
            throw new GitException('Hãy chọn thư mục gốc của repo.');
        }
    }

    /**
     * Làm gì: Xác nhận mã được chọn là một bản lưu Git có thật.
     * Cách làm:
     * 1. Kiểm tra mã nhận diện có đủ độ dài và chỉ gồm ký tự được phép.
     * 2. Nhờ Git xác nhận đây là bản lưu đang tồn tại; không có thì báo lỗi.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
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
     * Làm gì: Kiểm tra an toàn một giá trị chuỗi đầu vào (tên tệp, đường dẫn, nội dung...) trước khi truyền cho lệnh Git: đảm bảo không bị rỗng và không chứa ký tự NUL (\0) gây cắt cụt chuỗi lệnh.
     * Cách làm:
     * 1. Kiểm tra value === '' hoặc có chứa ký tự điều khiển "\0".
     * 2. Nếu vi phạm thì ném phần hỗ trợ tương ứng kèm tên trường label; ngược lại đưa ra kết quả value.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     */
    public static function assertPath(string $value, string $label): string
    {
        if ($value === '' || str_contains($value, "\0")) {
            throw new GitException("{$label} không được rỗng hoặc chứa ký tự NUL.");
        }

        return $value;
    }

    /**
     * Làm gì: Kiểm tra tên nhánh hoặc mã bản lưu trước khi đưa vào lệnh Git.
     * Cách làm:
     * 1. Bỏ khoảng trắng và từ chối tên rỗng hoặc cách viết không an toàn.
     * 2. Giữ tên hợp lệ để thao tác Git sử dụng.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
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
