<?php
/**
 * Làm gì: Chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitResult.php: giữ nội dung và trạng thái thành công hoặc thất bại của một lần chạy Git.
 */


declare(strict_types=1);

namespace App\Git;


final class GitRunner
{
    // Cứ mỗi 10.000 micro giây (= 0,01 giây) lại ghé xem git đã chạy xong chưa.
    private const POLL_INTERVAL_US = 10_000;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
     */
    public function __construct(
        private string $gitPath,
        private int $defaultTimeout = 30,
    ) {
    }

    /**
     * Làm gì: Chạy một lệnh Git và thu kết quả trong thời gian cho phép.
     * Cách làm:
     * 1. Kiểm tra thư mục, chuẩn bị đường nhận kết quả và thông tin môi trường.
     * 2. Chạy Git trực tiếp, đọc kết quả trong lúc chờ và dừng nếu quá thời gian.
     * 3. Thu phần kết quả còn lại, đóng tiến trình và dọn tệp tạm.
     * 4. Giữ đúng nội dung khi Git dùng dấu ngăn tệp đặc biệt; với văn bản thì thống nhất dấu xuống dòng.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitResult.php: giữ nội dung và trạng thái thành công hoặc thất bại của một lần chạy Git.
     *
     * @param list<string>               $args     Các phần của lệnh, ví dụ ['status', '--porcelain'] = `git status --porcelain`
     * @param string|null                $cwd      Thư mục chạy lệnh (null = thư mục hiện tại của máy chủ)
     * @param int|null                   $timeout  Số giây tối đa (null = dùng giá trị mặc định)
     * @param array<string, string>|null $extraEnv Biến môi trường bổ sung cho duy nhất lần chạy này (vd. header xác thực tạm)
     * @throws GitException khi không chạy được hoặc quá thời gian chờ
     */
    public function run(array $args, ?string $cwd = null, ?int $timeout = null, ?array $extraEnv = null): GitResult
    {
        $timeout ??= $this->defaultTimeout;

        if ($cwd !== null && !is_dir($cwd)) {
            throw new GitException("Thư mục làm việc không tồn tại: {$cwd}");
        }

        // "Đường ống" (pipe) giống như một ống nước nối git với ứng dụng: git đổ chữ vào, ta hứng ở đầu kia.
        // Số 0 = ống đưa dữ liệu VÀO git, 1 = ống kết quả, 2 = ống báo lỗi.
        // Windows không cho đọc ống kiểu "có gì đọc nấy, không chờ", nên trên Windows ghi ra file tạm.
        $useTempFiles = PHP_OS_FAMILY === 'Windows';
        $outFile = $errFile = null;

        if ($useTempFiles) {
            $outFile = $this->makeTempFile();
            $errFile = $this->makeTempFile();
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['file', $outFile, 'w'],
                2 => ['file', $errFile, 'w'],
            ];
        } else {
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
        }

        // Biến môi trường = các "ghi chú" hệ điều hành gửi kèm cho chương trình khi khởi động.
        // Giữ nguyên các ghi chú hiện có (Windows cần chúng để chạy), chỉ thêm 2 cái:
        //   LC_ALL=C              : git trả lời bằng tiếng Anh chuẩn, để code đọc kết quả không bị lệch.
        //   GIT_TERMINAL_PROMPT=0 : cấm git dừng lại hỏi mật khẩu (không ai ở đó để gõ, sẽ treo mãi).
        $env = array_merge(getenv(), [
            'LC_ALL' => 'C',
            'GIT_TERMINAL_PROMPT' => '0',
        ], $extraEnv ?? []);

        // Ghép thành lệnh hoàn chỉnh, vd. ['git', 'status'], rồi khởi động (bypass_shell = không đi qua shell).
        $command = array_merge([$this->gitPath], array_values($args));
        $process = @proc_open($command, $descriptors, $pipes, $cwd, $env, ['bypass_shell' => true]);

        if (!is_resource($process)) {
            $this->cleanup($outFile, $errFile);
            throw new GitException("Không thể khởi chạy git tại: {$this->gitPath}");
        }

        // Không gửi dữ liệu vào stdin; đóng ngay để git không chờ nhập.
        fclose($pipes[0]);

        $stdout = '';
        $stderr = '';
        // Đặt chế độ "không chờ": khi đọc ống mà chưa có chữ nào thì đi tiếp luôn, không đứng đợi.
        if (!$useTempFiles) {
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
        }

        // Hạn chót = bây giờ + số giây cho phép.
        $deadline = microtime(true) + $timeout;
        $exitCode = -1;

        // Vòng lặp canh chừng git. Phải đọc ống liên tục: nếu ống đầy mà không ai đọc,
        // git sẽ đứng chờ mãi và không bao giờ kết thúc.
        while (true) {
            if (!$useTempFiles) {
                $stdout .= (string) fread($pipes[1], 8192);
                $stderr .= (string) fread($pipes[2], 8192);
            }

            $status = proc_get_status($process);
            if (!$status['running']) {
                // exitcode chỉ đáng tin ở lần đầu thấy tiến trình đã kết thúc.
                $exitCode = $status['exitcode'];
                break;
            }

            if (microtime(true) >= $deadline) {
                // Kết thúc cứng (SIGKILL) để chắc chắn không bị treo ở proc_close.
                proc_terminate($process, 9);
                if (!$useTempFiles) {
                    fclose($pipes[1]);
                    fclose($pipes[2]);
                }
                proc_close($process);
                $this->cleanup($outFile, $errFile);
                throw new GitException(
                    "Lệnh git vượt quá thời gian chờ ({$timeout} giây) và đã bị dừng.",
                );
            }

            // Nghỉ một chút (0,01 giây) rồi kiểm tra lại, để không làm máy bận vô ích.
            usleep(self::POLL_INTERVAL_US);
        }

        if ($useTempFiles) {
            proc_close($process);
            $stdout = (string) file_get_contents($outFile);
            $stderr = (string) file_get_contents($errFile);
            $this->cleanup($outFile, $errFile);
        } else {
            // Git đã thoát; chỉ đọc dữ liệu sẵn có vì tiến trình con có thể vẫn giữ pipe mở.
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        // Windows xuống dòng bằng "\r\n", Linux bằng "\n" -> đổi hết về "\n" cho thống nhất.
        // Riêng khi lệnh có cờ '-z' (tách bản ghi bằng ký tự NUL), giữ nguyên byte gốc để tránh làm hỏng tên file.
        return new GitResult(
            in_array('-z', $args, true) ? $stdout : str_replace("\r\n", "\n", $stdout),
            $stderr,
            $exitCode,
        );
    }

    /**
     * Làm gì: Kiểm tra xem một thư mục trên máy có phải là (hoặc nằm bên trong) một kho Git hợp lệ hay không.
     * Cách làm:
     * 1. Nếu đường dẫn không phải thư mục tồn tại thì trả sai ngay.
     * 2. Hỏi Git xem thư mục đó có nằm trong vùng làm việc (work-tree) của kho Git không.
     * 3. Chỉ trả đúng khi lệnh thành công và Git trả lời đúng chữ "đúng".
     */
    public function isRepository(string $path): bool
    {
        if (!is_dir($path)) {
            return false;
        }

        $result = $this->run(['rev-parse', '--is-inside-work-tree'], $path);

        return $result->isSuccess() && trim($result->stdout) === 'true';
    }

    /**
     * Làm gì: Tạo một tệp tạm rỗng trong thư mục tạm của hệ điều hành để làm nơi chứa đầu ra của tiến trình Git (chỉ sử dụng khi ứng dụng chạy trên Windows).
     * Cách làm:
     * 1. Tạo tệp tạm với tiền tố 'gitgui' trong thư mục temp của hệ thống.
     * 2. Nếu kết quả là sai (hết ổ đĩa hoặc thiếu quyền ghi) thì ném phần hỗ trợ tương ứng.
     * 3. Đưa ra kết quả đường dẫn tệp tạm.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     */
    private function makeTempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'gitgui');
        if ($file === false) {
            throw new GitException('Không tạo được file tạm để đọc đầu ra của git.');
        }

        return $file;
    }

    /**
     * Làm gì: Dọn các tệp tạm đã dùng khi chạy Git.
     * Cách làm:
     * 1. Xem từng đường dẫn tệp tạm được cung cấp.
     * 2. Xóa tệp còn tồn tại để không để lại kết quả cũ cho lần chạy sau.
     */
    private function cleanup(?string ...$files): void
    {
        foreach ($files as $file) {
            if ($file !== null && is_file($file)) {
                @unlink($file);
            }
        }
    }
}
