<?php

declare(strict_types=1);

namespace App\Git;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Đóng vai trò "người trực tiếp chạy lệnh Git" — đây là nơi DUY NHẤT trong toàn
 *   bộ ứng dụng thực sự khởi động tiến trình chương trình `git` của hệ điều hành.
 *   Hãy tưởng tượng thay vì bạn mở cửa sổ dòng lệnh và gõ `git status`, class này
 *   làm thay việc đó một cách an toàn: truyền danh sách tham số trực tiếp (không đi
 *   qua shell nên chống được lỗi chèn lệnh độc hại như `;`, `|`, `&`), hứng trọn vẹn
 *   kết quả đầu ra, canh thời gian để tự ngắt nếu lệnh bị treo, và xử lý tương thích
 *   cho cả Windows lẫn Linux/macOS.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ `GitLocator` (chạy thử `git --version`), `GitRepository` (chạy
 *     mọi lệnh trong repo), `InitializeRepository` (`git init`), `PushCommits` /
 *     `SyncRemoteRepository` (truyền `$extraEnv` chứa token xác thực tạm thời).
 *   - Gọi tới các hàm quản lý tiến trình của PHP: `proc_open()`, `proc_get_status()`,
 *     `proc_terminate()`, `proc_close()`, `fread()`, `stream_get_contents()`.
 *   - Tạo và trả về `GitResult`; ném `GitException` khi có lỗi hệ thống hoặc quá giờ.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Kiểm tra thư mục làm việc (`$cwd`) hợp lệ.
 *   2. Thiết lập kênh hứng dữ liệu: trên Linux/macOS dùng đường ống (pipe) không chặn;
 *      trên Windows ghi ra file tạm để tránh lỗi đứng hình khi đọc ống.
 *   3. Thiết lập biến môi trường chuẩn (`LC_ALL=C` để Git luôn nói tiếng Anh dễ phân tích,
 *      `GIT_TERMINAL_PROMPT=0` để Git không bao giờ dừng lại chờ gõ mật khẩu).
 *   4. Chạy vòng lặp theo dõi tiến trình mỗi 0,01 giây: vừa hút dữ liệu tránh đầy ống,
 *      vừa canh quá hạn (`$deadline`) để dừng cứng tiến trình nếu bị treo.
 *   5. Đọc nốt phần dữ liệu còn lại, dọn sạch pipe/file tạm, chuẩn hóa ký tự xuống dòng
 *      và trả về đối tượng `GitResult`.
 * =============================================================================
 */
final class GitRunner
{
    // Cứ mỗi 10.000 micro giây (= 0,01 giây) lại ghé xem git đã chạy xong chưa.
    private const POLL_INTERVAL_US = 10_000;

    /**
     * Chức năng:
     *   Khởi tạo bộ chạy lệnh Git với đường dẫn tới file thực thi Git và thời gian chờ mặc định.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $gitPath        (string): Đường dẫn tới chương trình Git (do `GitLocator::locate()` tìm ra).
     *       + $defaultTimeout (int): Số giây tối đa cho phép một lệnh chạy (mặc định 30 giây).
     *   - Đầu ra: Đối tượng `GitRunner` sẵn sàng thực thi các lệnh Git.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu thông tin cấu hình vào thuộc tính private.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$gitPath` và `$defaultTimeout` để dùng trong mọi lần gọi `run()`.
     */
    public function __construct(
        private string $gitPath,
        private int $defaultTimeout = 30,
    ) {
    }

    /**
     * Chức năng:
     *   Khởi chạy một lệnh Git với danh sách tham số cho trước, theo dõi tiến trình cho đến khi
     *   hoàn tất (hoặc ngắt nếu quá thời gian chờ) và gom toàn bộ kết quả vào một `GitResult`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $args     (list<string>): Các phần của lệnh, ví dụ `['status', '--porcelain']` = `git status --porcelain`.
     *       + $cwd      (string|null): Thư mục chạy lệnh (null = thư mục hiện tại của tiến trình PHP).
     *       + $timeout  (int|null): Giới hạn giây chạy riêng cho lệnh này (null = lấy `$defaultTimeout`).
     *       + $extraEnv (array<string, string>|null): Biến môi trường bổ sung chỉ áp dụng cho duy nhất lần chạy này (vd. header xác thực GitHub).
     *   - Đầu ra: (GitResult) Chứa `stdout`, `stderr`, và `exitCode`.
     *   - Ngoại lệ: Ném `GitException` nếu thư mục không tồn tại, không mở được Git hoặc chạy quá thời gian chờ.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->makeTempFile()` và `$this->cleanup()` khi chạy trên Windows.
     *   - Gọi hàm hệ thống PHP `proc_open()`, `proc_get_status()`, `proc_terminate()`, `proc_close()`,
     *     `stream_set_blocking()`, `fread()`, `stream_get_contents()`, `usleep()`.
     *   - Khởi tạo `new GitResult(...)` hoặc ném `new GitException(...)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy thời gian chờ và xác nhận thư mục `$cwd` tồn tại (nếu có truyền).
     *   - Bước 2: Chuẩn bị kênh nhận đầu ra: trên Windows tạo 2 file tạm cho stdout/stderr;
     *     trên Linux/macOS dùng 2 đường ống (pipe).
     *   - Bước 3: Trộn biến môi trường hiện tại với `LC_ALL=C`, `GIT_TERMINAL_PROMPT=0` và `$extraEnv`.
     *   - Bước 4: Gọi `proc_open` với `bypass_shell => true` để chạy thẳng `git` an toàn, rồi đóng ngay stdin (`$pipes[0]`).
     *   - Bước 5: Chạy vòng lặp mỗi 0,01 giây: đọc dần pipe (nếu không phải Windows), kiểm tra
     *     xem Git đã dừng chưa; nếu quá `$deadline` thì buộc dừng (SIGKILL), dọn dẹp và ném `GitException`.
     *   - Bước 6: Khi Git đã kết thúc, đọc hết dữ liệu còn sót, đóng tiến trình/xóa file tạm.
     *   - Bước 7: Chuẩn hóa `\r\n` thành `\n` (trừ khi có cờ `-z` dùng định dạng nhị phân NUL) và trả về `GitResult`.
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
     * Chức năng:
     *   Kiểm tra xem một thư mục trên máy có phải là (hoặc nằm bên trong) một repo Git hợp lệ hay không.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $path (string) - Đường dẫn thư mục cần kiểm tra.
     *   - Đầu ra: (bool) `true` nếu nằm trong vùng làm việc của một repo Git, `false` nếu không.
     *
     * Gọi đến đâu:
     *   - Gọi `is_dir($path)` của PHP.
     *   - Gọi `$this->run(['rev-parse', '--is-inside-work-tree'], $path)` (chạy `git rev-parse --is-inside-work-tree`).
     *   - Gọi `GitResult::isSuccess()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu `$path` không phải thư mục tồn tại thì trả `false` ngay.
     *   - Bước 2: Hỏi Git xem thư mục đó có nằm trong vùng làm việc (work-tree) của kho Git không.
     *   - Bước 3: Chỉ trả `true` khi lệnh thành công và Git trả lời đúng chữ `"true"`.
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
     * Chức năng:
     *   Tạo một file tạm rỗng trong thư mục tạm của hệ điều hành để làm nơi chứa đầu ra
     *   của tiến trình Git (chỉ sử dụng khi ứng dụng chạy trên Windows).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (string) Đường dẫn đầy đủ tới file tạm vừa tạo.
     *   - Ngoại lệ: Ném `GitException` nếu hệ điều hành không cho tạo file tạm.
     *
     * Gọi đến đâu:
     *   - Gọi `sys_get_temp_dir()` và `tempnam()` của PHP.
     *   - Ném `GitException` khi thất bại.
     *
     * Cách hoạt động:
     *   - Bước 1: Tạo file tạm với tiền tố `'gitgui'` trong thư mục temp của hệ thống.
     *   - Bước 2: Nếu kết quả là `false` (hết ổ đĩa hoặc thiếu quyền ghi) thì ném `GitException`.
     *   - Bước 3: Trả về đường dẫn file tạm.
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
     * Chức năng:
     *   Xóa sạch một hoặc nhiều file tạm sau khi đã đọc xong đầu ra của Git để không để lại rác trên ổ đĩa.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `...$files` (?string) - Danh sách đường dẫn các file tạm cần xóa (có thể có phần tử null).
     *   - Đầu ra: Không trả về giá trị (void).
     *
     * Gọi đến đâu:
     *   - Gọi `is_file()` và `@unlink()` của PHP.
     *
     * Cách hoạt động:
     *   - Bước 1: Duyệt qua từng đường dẫn file trong danh sách.
     *   - Bước 2: Nếu đường dẫn khác null và file thực sự còn tồn tại trên ổ đĩa thì xóa bỏ (dùng `@` để tránh cảnh báo nếu file đã bị xóa trước đó).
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
