<?php

declare(strict_types=1);

namespace App\Git;

/*
 * "NGƯỜI CHẠY LỆNH GIT" — nơi DUY NHẤT trong ứng dụng thực sự khởi động chương trình git.
 *
 * Giống như bạn gõ `git status` vào terminal rồi đọc chữ hiện ra, class này làm việc đó tự động:
 *   1. Khởi động git với các tham số cần thiết.
 *   2. Hứng toàn bộ chữ git in ra (kết quả + thông báo lỗi).
 *   3. Canh giờ: git chạy quá lâu thì "tắt nóng" để ứng dụng không bị treo.
 *   4. Trả về một GitResult (biên bản: kết quả, lỗi, mã kết thúc).
 *
 * An toàn: các tham số được đưa thẳng cho git dưới dạng danh sách, KHÔNG đi qua "shell"
 * (trình thông dịch lệnh). Nhờ vậy dù người dùng nhập ký tự lạ như ; | & thì cũng không
 * thể chèn thêm lệnh nguy hiểm.
 */
final class GitRunner
{
    // Cứ mỗi 10.000 micro giây (= 0,01 giây) lại ghé xem git đã chạy xong chưa.
    private const POLL_INTERVAL_US = 10_000;

    /**
     * @param string $gitPath        Đường dẫn tới chương trình git (do GitLocator tìm ra).
     * @param int    $defaultTimeout Số giây tối đa mỗi lệnh được chạy, nếu không chỉ định riêng.
     */
    public function __construct(
        private string $gitPath,
        private int $defaultTimeout = 30,
    ) {
    }

    /**
     * Chạy một lệnh git và chờ nó chạy xong.
     *
     * Các bước:
     *   1. Kiểm tra thư mục làm việc có tồn tại.
     *   2. Chuẩn bị "đường ống" để hứng chữ git in ra (trên Windows thì ghi ra file tạm).
     *   3. Đặt ngôn ngữ của git là tiếng Anh chuẩn (để đọc kết quả ổn định), và cấm git hỏi mật khẩu.
     *   4. Khởi động git, rồi lặp: đọc bớt chữ git in ra -> xem git xong chưa -> xem đã hết giờ chưa.
     *   5. Xong thì đọc nốt phần còn lại, dọn dẹp, trả về biên bản kết quả.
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
            // Đọc nốt phần dữ liệu còn lại trong pipe.
            stream_set_blocking($pipes[1], true);
            stream_set_blocking($pipes[2], true);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        // Windows xuống dòng bằng "\r\n", Linux bằng "\n" -> đổi hết về "\n" cho thống nhất.
        return new GitResult(
            in_array('-z', $args, true) ? $stdout : str_replace("\r\n", "\n", $stdout),
            $stderr,
            $exitCode,
        );
    }

    // Thư mục này có nằm trong một repo git không?
    // Cách làm: hỏi git "đây có phải bên trong vùng làm việc của repo không?" và chờ câu trả lời "true".
    public function isRepository(string $path): bool
    {
        if (!is_dir($path)) {
            return false;
        }

        $result = $this->run(['rev-parse', '--is-inside-work-tree'], $path);

        return $result->isSuccess() && trim($result->stdout) === 'true';
    }

    // Tạo một file tạm rỗng (trong thư mục tạm của hệ điều hành) để git ghi kết quả vào. Dùng trên Windows.
    private function makeTempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'gitgui');
        if ($file === false) {
            throw new GitException('Không tạo được file tạm để đọc đầu ra của git.');
        }

        return $file;
    }

    // Xoá các file tạm đã dùng xong (bỏ qua nếu không có hoặc đã bị xoá).
    private function cleanup(?string ...$files): void
    {
        foreach ($files as $file) {
            if ($file !== null && is_file($file)) {
                @unlink($file);
            }
        }
    }
}
