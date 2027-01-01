<?php
/**
 * Làm gì: Dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);



namespace App\GitHub\Api;

use App\GitHub\GitHubException;


final class GitHubCliClient
{
    private readonly ?string $binary;
    private readonly string $configDir;
    private readonly string $logFile;
    private readonly string $pidFile;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
     */
    public function __construct(?string $binary = null, ?string $stateDir = null)
    {
        $this->binary = $binary !== null ? ($binary !== '' ? $binary : null) : self::locateBinary();
        $base = $stateDir ?? self::defaultStateDir();
        $this->configDir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'gh';
        $this->logFile = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'gh-login.log';
        $this->pidFile = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'gh-login.pid';
    }

    /**
     * Làm gì: Cho biết máy hiện tại có sẵn công cụ GitHub CLI (gh) để sử dụng hay không.
     */
    public function isAvailable(): bool
    {
        return $this->binary !== null;
    }

    /**
     * Làm gì: Đưa ra kết quả đường dẫn đầy đủ của tệp thực thi gh đã tìm thấy (nếu có).
     */
    public function binaryPath(): ?string
    {
        return $this->binary;
    }

    /**
     * Làm gì: Bắt đầu đăng nhập GitHub bằng chương trình gh và lấy mã xác nhận.
     * Cách làm:
     * 1. Kiểm tra có gh, chuẩn bị nơi lưu riêng và dọn lần đăng nhập cũ.
     * 2. Chạy đăng nhập ở nền theo hệ điều hành đang.
     * 3. Đọc mã xác nhận để giao diện hướng dẫn người dùng mở trình duyệt.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @return array{userCode: string, verificationUri: string, expiresIn: int, interval: int}
     */
    public function startWebLogin(): array
    {
        if ($this->binary === null) {
            throw new GitHubException('Không tìm thấy GitHub CLI (gh) trên máy.', 501);
        }

        $this->cancelPending();
        $this->clearAuthConfig();
        $this->ensureDirs();

        if (DIRECTORY_SEPARATOR === '\\') {
            $this->spawnWindows();
        } else {
            $this->spawnUnix();
        }

        // Chờ tối đa 8 giây để `gh` in mã xác nhận 1 lần (XXXX-XXXX) ra tệp log.
        $deadline = microtime(true) + 8.0;
        $userCode = null;
        $verificationUri = 'https://github.com/login/device';

        while (microtime(true) < $deadline) {
            $content = is_file($this->logFile) ? (string) @file_get_contents($this->logFile) : '';
            // Bắt mã xác nhận 1 lần dạng 4 ký tự chữ/số in hoa - 4 ký tự chữ/số in hoa.
            if (preg_match('/\b([A-Z0-9]{4}-[A-Z0-9]{4})\b/', $content, $codeMatch) === 1) {
                $userCode = $codeMatch[1];
                if (preg_match('#https://github\.com/login/device\S*#', $content, $urlMatch) === 1) {
                    $verificationUri = rtrim($urlMatch[0], ".,)\r\n");
                }
                break;
            }
            // Nếu tiến trình gh đã tự thoát và có in thông báo lỗi thì dừng chờ ngay.
            if (!$this->isLoginProcessRunning() && $content !== '') {
                break;
            }
            usleep(100_000);
        }

        if ($userCode === null) {
            $output = is_file($this->logFile) ? trim((string) @file_get_contents($this->logFile)) : '';
            $this->cancelPending();
            $detail = $output !== '' ? preg_replace('/\s+/', ' ', $output) : 'không nhận được mã xác nhận từ GitHub CLI.';
            throw new GitHubException('Không khởi tạo được đăng nhập GitHub CLI: ' . $detail, 502);
        }

        return [
            'userCode' => $userCode,
            'verificationUri' => $verificationUri,
            'expiresIn' => 900,
            'interval' => 5,
        ];
    }

    /**
     * Làm gì: Kiểm tra lần đăng nhập bằng gh đã hoàn tất chưa.
     * Cách làm:
     * 1. Kiểm tra chương trình gh và thông tin của lần đăng nhập đang chờ.
     * 2. Đọc dấu hiệu đăng nhập xong hoặc xem tiến trình còn chạy không.
     * 3. Báo đang chờ, thành công hoặc lỗi phù hợp với trạng thái tìm được.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @return array{status: 'pending'}|array{status: 'authorized', user: array{login: string, name: string, email: ?string, avatarUrl: string, profileUrl: string}}
     */
    public function pollWebLogin(): array
    {
        if ($this->binary === null) {
            throw new GitHubException('Không tìm thấy GitHub CLI (gh) trên máy.', 501);
        }

        if ($this->hasHostsToken()) {
            $user = $this->fetchAuthenticatedUser();
            $this->cleanupLoginArtifacts();

            return ['status' => 'authorized', 'user' => $user];
        }

        if ($this->isLoginProcessRunning()) {
            return ['status' => 'pending'];
        }

        // Quá trình gh đã kết thúc: kiểm tra lại lần cuối phòng race condition khi ghi hosts.yml
        if ($this->hasHostsToken()) {
            $user = $this->fetchAuthenticatedUser();
            $this->cleanupLoginArtifacts();

            return ['status' => 'authorized', 'user' => $user];
        }

        $log = is_file($this->logFile) ? trim((string) @file_get_contents($this->logFile)) : '';
        $this->cleanupLoginArtifacts();

        if (stripos($log, 'denied') !== false) {
            throw new GitHubException('Bạn đã từ chối cấp quyền đăng nhập trên GitHub.', 403);
        }
        if (stripos($log, 'expired') !== false) {
            throw new GitHubException('Mã xác nhận đã hết hạn. Hãy bấm đăng nhập lại.', 410);
        }

        throw new GitHubException('Phiên đăng nhập trình duyệt đã dừng trước khi hoàn tất. Hãy thử lại.', 400);
    }

    /**
     * Làm gì: Dừng lần đăng nhập bằng gh đang chờ.
     * Cách làm:
     * 1. Đọc số hiệu tiến trình đăng nhập đã ghi nhớ.
     * 2. Dừng tiến trình còn tồn tại theo cách của hệ điều hành.
     * 3. Dọn các tệp tạm của lần đăng nhập.
     */
    public function cancelPending(): void
    {
        $pid = $this->readPid();
        if ($pid !== null && $pid > 0) {
            if (DIRECTORY_SEPARATOR === '\\') {
                @exec('taskkill /PID ' . $pid . ' /T /F 2>NUL');
            } else {
                if (function_exists('posix_kill')) {
                    @posix_kill($pid, 15);
                } else {
                    @exec('kill -TERM ' . $pid . ' 2>/dev/null');
                }
            }
        }
        $this->cleanupLoginArtifacts();
    }

    /**
     * Làm gì: Xóa lần đăng nhập gh riêng của ứng dụng.
     * Cách làm:
     * 1. Hủy quá trình đăng nhập còn đang chờ.
     * 2. Nếu đã có tài khoản thì nhờ gh đăng xuất.
     * 3. Xóa thông tin đăng nhập còn giữ trong thư mục riêng.
     */
    public function logout(): void
    {
        $this->cancelPending();
        if ($this->binary !== null && $this->hasHostsToken()) {
            $this->runGh(['auth', 'logout', '--hostname', 'github.com']);
        }
        $this->clearAuthConfig();
    }

    /**
     * Làm gì: Đọc hồ sơ tài khoản đang đăng nhập bằng gh.
     * Cách làm:
     * 1. Nhờ gh đọc thông tin tài khoản và kiểm tra kết quả.
     * 2. Lấy các thông tin cần hiển thị.
     * 3. Thử bổ sung email chính nếu email công khai đang để trống.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @return array{login: string, name: string, email: ?string, avatarUrl: string, profileUrl: string}
     */
    public function fetchAuthenticatedUser(): array
    {
        $res = $this->runGh(['api', 'user']);
        if ($res['exitCode'] !== 0) {
            throw new GitHubException('Không đọc được thông tin tài khoản từ GitHub CLI.', 502);
        }
        $data = json_decode($res['stdout'], true);
        if (!is_array($data) || !is_string($data['login'] ?? null) || trim($data['login']) === '') {
            throw new GitHubException('Phản hồi tài khoản từ GitHub CLI không hợp lệ.', 502);
        }

        $login = trim($data['login']);
        $name = is_string($data['name'] ?? null) && trim($data['name']) !== '' ? trim($data['name']) : $login;
        $email = is_string($data['email'] ?? null) && trim($data['email']) !== '' ? trim($data['email']) : null;
        if ($email === null) {
            $email = $this->tryFetchPrimaryEmail();
        }

        return [
            'login' => $login,
            'name' => $name,
            'email' => $email,
            'avatarUrl' => is_string($data['avatar_url'] ?? null) ? $data['avatar_url'] : '',
            'profileUrl' => is_string($data['html_url'] ?? null) ? $data['html_url'] : ('https://github.com/' . rawurlencode($login)),
        ];
    }

    /**
     * Làm gì: Nhờ gh liệt kê các kho mà tài khoản có thể xem.
     * Cách làm:
     * 1. Kiểm tra số lượng kho cần đọc.
     * 2. Nhờ gh đọc danh sách kho của tài khoản và các kho được cấp quyền.
     * 3. Chỉ dùng danh sách dữ liệu hợp lệ.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchUserRepos(int $perPage = 100): array
    {
        $limit = max(1, min(100, $perPage));
        $res = $this->runGh(['api', "user/repos?affiliation=owner,collaborator,organization_member&sort=updated&direction=desc&per_page={$limit}"]);
        if ($res['exitCode'] !== 0) {
            $detail = trim($res['stderr']) !== '' ? trim($res['stderr']) : 'Không thể gọi GitHub CLI để lấy danh sách repository.';
            throw new GitHubException('Không tải được danh sách repository: ' . $detail, 502);
        }
        $decoded = json_decode($res['stdout'], true);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new GitHubException('Phản hồi danh sách repository từ GitHub CLI không hợp lệ.', 502);
        }

        return array_values(array_filter($decoded, 'is_array'));
    }

    /**
     * Làm gì: Nhờ gh đọc dữ liệu tại một địa chỉ GitHub.
     * Cách làm:
     * 1. Bỏ dấu đầu địa chỉ không cần thiết.
     * 2. Chạy yêu cầu đọc bằng gh và kiểm tra kết quả.
     * 3. Đọc dữ liệu nhận được hoặc báo lỗi khi không thể.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @return array<mixed>
     */
    public function apiGetJson(string $endpoint): array
    {
        $cleanEndpoint = ltrim($endpoint, '/');
        $res = $this->runGh(['api', $cleanEndpoint]);
        if ($res['exitCode'] !== 0) {
            $stderr = trim($res['stderr']);
            if (stripos($stderr, '404') !== false || stripos($stderr, 'Not Found') !== false) {
                throw new GitHubException('Không tìm thấy repository hoặc tệp trên GitHub.', 404);
            }
            if (stripos($stderr, '401') !== false || stripos($stderr, 'Bad credentials') !== false) {
                throw new GitHubException('Phiên GitHub đã hết hạn. Hãy đăng nhập lại.', 401);
            }
            throw new GitHubException('Không tải được dữ liệu từ GitHub CLI' . ($stderr !== '' ? ': ' . $stderr : '.'), 502);
        }

        $decoded = json_decode($res['stdout'], true);
        if (!is_array($decoded)) {
            throw new GitHubException('Phản hồi JSON từ GitHub CLI không hợp lệ.', 502);
        }

        return $decoded;
    }

    /**
     * Làm gì: Đọc mã truy cập từ gh để phần máy chủ dùng nội bộ.
     * Cách làm:
     * 1. Nếu không có gh thì không có mã để đọc.
     * 2. Nhờ gh đưa mã của tài khoản đang dùng và kiểm tra kết quả.
     * 3. Giữ mã ở phần xử lý trên máy, không gửi mã bí mật ra giao diện.
     */
    public function readAuthToken(): ?string
    {
        if ($this->binary === null) {
            return null;
        }
        $res = $this->runGh(['auth', 'token', '--hostname', 'github.com']);
        if ($res['exitCode'] !== 0) {
            return null;
        }
        $token = trim($res['stdout']);

        return $token !== '' ? $token : null;
    }

    /**
     * Làm gì: Nhờ gh tải nội dung tệp nguyên vẹn.
     * Cách làm:
     * 1. Chuẩn bị địa chỉ GitHub cần đọc.
     * 2. Chạy lệnh tải, kiểm tra thành công và giữ nguyên nội dung nhận được.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function apiGetRaw(string $endpoint): string
    {
        $cleanEndpoint = ltrim($endpoint, '/');
        $res = $this->runGh(['api', $cleanEndpoint]);
        if ($res['exitCode'] !== 0) {
            $stderr = trim($res['stderr']);
            if (stripos($stderr, '404') !== false || stripos($stderr, 'Not Found') !== false) {
                throw new GitHubException('Không tìm thấy nhánh hoặc tệp nén trên GitHub.', 404);
            }
            if (stripos($stderr, '401') !== false || stripos($stderr, 'Bad credentials') !== false) {
                throw new GitHubException('Phiên GitHub đã hết hạn. Hãy đăng nhập lại.', 401);
            }
            throw new GitHubException('Không tải được tệp ZIP từ GitHub CLI' . ($stderr !== '' ? ': ' . $stderr : '.'), 502);
        }
        if ($res['stdout'] === '') {
            throw new GitHubException('Tệp ZIP trả về từ GitHub bị rỗng.', 502);
        }

        return $res['stdout'];
    }

    /**
     * Làm gì: Nhờ gh tìm email chính đã được xác nhận.
     * Cách làm:
     * 1. Đọc danh sách email mà tài khoản được phép xem.
     * 2. Chọn email chính đã xác nhận hoặc để trống nếu không lấy được.
     */
    private function tryFetchPrimaryEmail(): ?string
    {
        $res = $this->runGh(['api', 'user/emails']);
        if ($res['exitCode'] !== 0) {
            return null;
        }
        $decoded = json_decode($res['stdout'], true);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            return null;
        }
        $fallback = null;
        foreach ($decoded as $entry) {
            if (!is_array($entry) || !is_string($entry['email'] ?? null) || trim($entry['email']) === '') {
                continue;
            }
            $addr = trim($entry['email']);
            if (!empty($entry['primary']) && !empty($entry['verified'])) {
                return $addr;
            }
            if ($fallback === null && !empty($entry['verified'])) {
                $fallback = $addr;
            }
        }

        return $fallback;
    }

    /**
     * Làm gì: Chạy đăng nhập gh ở nền trên Linux hoặc macOS.
     * Cách làm:
     * 1. Chuẩn bị đường dẫn và nơi ghi kết quả riêng.
     * 2. Chạy gh ở nền, chặn việc tự mở trình duyệt ngoài ý người.
     * 3. Ghi số hiệu tiến trình để có thể theo dõi hoặc hủy sau đó.
     */
    private function spawnUnix(): void
    {
        $bin = escapeshellarg((string) $this->binary);
        $cfg = escapeshellarg($this->configDir);
        $log = escapeshellarg($this->logFile);
        $pid = escapeshellarg($this->pidFile);

        // Chạy nền tách biệt stdin/stdout/stderr để PHP trả về ngay mã xác nhận 1 lần mà không bị nghẽn.
        $noopBrowser = escapeshellarg(self::noopBrowser());
        $cmd = sprintf(
            'GH_CONFIG_DIR=%s GH_BROWSER=%s BROWSER=%s GH_PROMPT_DISABLED=0 sh -c %s',
            $cfg,
            $noopBrowser,
            $noopBrowser,
            escapeshellarg("printf '\\n' | {$bin} auth login --hostname github.com --git-protocol https --web --scopes workflow --skip-ssh-key --insecure-storage >{$log} 2>&1 </dev/null & echo \$! >{$pid}"),
        );
        @exec($cmd);
        if (is_file($this->logFile)) {
            @chmod($this->logFile, 0600);
        }
    }

    /**
     * Làm gì: Chạy đăng nhập gh ở nền trên Windows.
     * Cách làm:
     * 1. Chuẩn bị môi trường và lệnh chạy với đường dẫn an toàn.
     * 2. Khởi động gh ở nền và ghi kết quả vào nơi riêng.
     * 3. Giữ số hiệu tiến trình để theo dõi hoặc hủy khi cần.
     */
    private function spawnWindows(): void
    {
        $env = $this->ghEnv();
        $cmd = sprintf(
            'cmd /C "echo. | %s auth login --hostname github.com --git-protocol https --web --scopes workflow --skip-ssh-key --insecure-storage > %s 2>&1"',
            escapeshellarg((string) $this->binary),
            escapeshellarg($this->logFile),
        );
        $spec = [
            0 => ['pipe', 'r'],
            1 => ['file', 'NUL', 'w'],
            2 => ['file', 'NUL', 'w'],
        ];
        $proc = @proc_open($cmd, $spec, $pipes, null, $env);
        if (is_resource($proc)) {
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            $status = proc_get_status($proc);
            if (!empty($status['pid'])) {
                @file_put_contents($this->pidFile, (string) $status['pid']);
            }
        }
    }

    /**
     * Làm gì: Chạy một lệnh gh và thu kết quả.
     * Cách làm:
     * 1. Nếu không tìm thấy gh thì báo không thể chạy.
     * 2. Chạy trực tiếp với danh sách thông tin đưa vào, không ghép thành lệnh tùy ý.
     * 3. Thu nội dung kết quả, chi tiết lỗi và mã kết thúc.
     *
     * @param list<string> $args
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runGh(array $args): array
    {
        if ($this->binary === null) {
            return ['exitCode' => 127, 'stdout' => '', 'stderr' => 'gh not found'];
        }
        // Truyền command dưới dạng mảng để tránh shell phân tách chuỗi (an toàn trước command injection).
        $command = array_merge([$this->binary], $args);
        $spec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open($command, $spec, $pipes, null, $this->ghEnv());
        if (!is_resource($proc)) {
            return ['exitCode' => 1, 'stdout' => '', 'stderr' => 'Không chạy được gh'];
        }
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        return ['exitCode' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /**
     * Làm gì: Xem tiến trình đăng nhập đã ghi nhớ còn hoạt động không.
     * Cách làm:
     * 1. Đọc số hiệu tiến trình từ tệp tạm.
     * 2. Nhờ hệ điều hành kiểm tra đúng tiến trình đó còn tồn tại hay không.
     */
    private function isLoginProcessRunning(): bool
    {
        $pid = $this->readPid();
        if ($pid === null || $pid <= 0) {
            return false;
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            $out = [];
            @exec('tasklist /FI "PID eq ' . $pid . '" 2>NUL', $out);
            return str_contains(implode("\n", $out), (string) $pid);
        }
        if (function_exists('posix_kill')) {
            // Tín hiệu 0 không dừng tiến trình mà chỉ hỏi hệ điều hành xem PID đó còn tồn tại hay không.
            return @posix_kill($pid, 0);
        }

        return is_dir('/proc/' . $pid);
    }

    /**
     * Làm gì: Đọc số hiệu tiến trình đăng nhập từ tệp tạm.
     * Cách làm:
     * 1. Nếu không có tệp thì xem như chưa ghi nhận tiến trình.
     * 2. Đọc nội dung và chỉ nhận khi đó là một số hợp lệ.
     */
    private function readPid(): ?int
    {
        if (!is_file($this->pidFile)) {
            return null;
        }
        $raw = trim((string) @file_get_contents($this->pidFile));

        return ctype_digit($raw) ? (int) $raw : null;
    }

    /**
     * Làm gì: Kiểm tra gh đã lưu dấu hiệu đăng nhập trong thư mục riêng chưa.
     * Cách làm:
     * 1. Tìm tệp chứa thông tin tài khoản của gh.
     * 2. Đọc tệp và tìm mục mã truy cập để nhận biết đăng nhập đã hoàn tất.
     */
    private function hasHostsToken(): bool
    {
        $hostsFile = $this->configDir . DIRECTORY_SEPARATOR . 'hosts.yml';
        if (!is_file($hostsFile)) {
            return false;
        }
        $content = @file_get_contents($hostsFile);

        return is_string($content) && str_contains($content, 'oauth_token:');
    }

    /**
     * Làm gì: Xóa hai tệp tạm sinh ra trong quá trình đăng nhập trình duyệt (gh-login.log và gh-login.pid).
     */
    private function cleanupLoginArtifacts(): void
    {
        @unlink($this->logFile);
        @unlink($this->pidFile);
    }

    /**
     * Làm gì: Xóa tệp lưu chứng thực hosts.yml của GitHub CLI trong thư mục riêng của ứng dụng.
     */
    private function clearAuthConfig(): void
    {
        @unlink($this->configDir . DIRECTORY_SEPARATOR . 'hosts.yml');
    }

    /**
     * Làm gì: Chuẩn bị thư mục giữ đăng nhập riêng của ứng dụng.
     * Cách làm:
     * 1. Tạo thư mục nếu chưa tồn tại.
     * 2. Giới hạn quyền truy cập để tài khoản khác trên máy không đọc được thông tin bí mật.
     */
    private function ensureDirs(): void
    {
        if (!is_dir($this->configDir)) {
            @mkdir($this->configDir, 0700, true);
        }
        if (DIRECTORY_SEPARATOR === '/') {
            @chmod(dirname($this->configDir), 0700);
            @chmod($this->configDir, 0700);
        }
    }

    /**
     * Làm gì: Chuẩn bị môi trường chạy gh tách khỏi các chương trình khác.
     * Cách làm:
     * 1. Giữ các thông tin môi trường cần thiết của máy.
     * 2. Chọn nơi lưu cấu hình riêng và tắt các câu hỏi tương tác.
     * 3. Ngăn gh tự mở trình duyệt để người dùng điều khiển việc đăng nhập từ giao diện.
     *
     * @return array<string, string>
     */
    private function ghEnv(): array
    {
        $env = getenv();
        $result = is_array($env) ? array_filter($env, 'is_string') : [];
        $result['GH_CONFIG_DIR'] = $this->configDir;
        $result['GH_BROWSER'] = self::noopBrowser();
        $result['BROWSER'] = $result['GH_BROWSER'];
        $result['GH_PROMPT_DISABLED'] = '1';

        return $result;
    }

    /**
     * Làm gì: Chọn một lệnh rỗng để ngăn gh tự mở trình duyệt.
     * Cách làm:
     * 1. Xem hệ điều hành đang.
     * 2. Chọn lệnh chỉ kết thúc thành công mà không mở trang nào.
     */
    private static function noopBrowser(): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return 'cmd /c exit 0';
        }

        return is_executable('/bin/true') ? '/bin/true' : 'true';
    }

    /**
     * Làm gì: Tìm chương trình gh dùng được trên máy.
     * Cách làm:
     * 1. Thử tên chương trình phù hợp trong các thư mục hệ thống đã khai báo.
     * 2. Ưu tiên bản trên máy, nếu chưa có thì tìm bản đi kèm bộ cài.
     */
    private static function locateBinary(): ?string
    {
        $pathEnv = getenv('PATH');
        $names = DIRECTORY_SEPARATOR === '\\' ? ['gh.exe', 'gh.cmd', 'gh'] : ['gh'];
        if (is_string($pathEnv) && $pathEnv !== '') {
            foreach (explode(PATH_SEPARATOR, $pathEnv) as $dir) {
                $dir = trim($dir);
                if ($dir === '') {
                    continue;
                }
                foreach ($names as $name) {
                    $candidate = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
                    if (is_file($candidate) && (DIRECTORY_SEPARATOR === '\\' || is_executable($candidate))) {
                        return $candidate;
                    }
                }
            }
        }

        // Dự phòng: kiểm tra bản `gh` đi kèm bộ cài ứng dụng (nếu có khai báo qua biến môi trường).
        $bundled = getenv('GIT_GUI_BUNDLED_GH');
        if (is_string($bundled)) {
            $bundled = trim($bundled);
            if ($bundled !== '' && is_file($bundled) && (DIRECTORY_SEPARATOR === '\\' || is_executable($bundled))) {
                return $bundled;
            }
        }

        return null;
    }

    /**
     * Làm gì: Chọn nơi lưu cài đặt của ứng dụng ở ngoài kho Git.
     * Cách làm:
     * 1. Ưu tiên thư mục cấu hình do hệ thống cung cấp.
     * 2. Nếu chưa có thì dùng thư mục cấu hình trong thư mục cá nhân.
     * 3. Đặt phần lưu của Git GUI vào thư mục riêng để không lẫn với mã nguồn.
     */
    private static function defaultStateDir(): string
    {
        $xdg = getenv('XDG_CONFIG_HOME');
        if (is_string($xdg) && trim($xdg) !== '') {
            $base = rtrim($xdg, '/\\');
        } else {
            $home = getenv('HOME') ?: getenv('USERPROFILE') ?: '';
            $base = $home !== ''
                ? rtrim($home, '/\\') . DIRECTORY_SEPARATOR . '.config'
                : rtrim(sys_get_temp_dir(), '/\\');
        }

        return $base . DIRECTORY_SEPARATOR . 'git-gui';
    }
}
