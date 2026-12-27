<?php

declare(strict_types=1);

namespace App\GitHub;

/**
 * Tích hợp trực tiếp GitHub CLI (`gh`) để đăng nhập bằng trình duyệt (`gh auth login --web`)
 * mà không cần người dùng tự tạo OAuth App / Client ID.
 */
final class GitHubCliClient
{
    private readonly ?string $binary;
    private readonly string $configDir;
    private readonly string $logFile;
    private readonly string $pidFile;

    public function __construct(?string $binary = null, ?string $stateDir = null)
    {
        $this->binary = $binary !== null ? ($binary !== '' ? $binary : null) : self::locateBinary();
        $base = $stateDir ?? self::defaultStateDir();
        $this->configDir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'gh';
        $this->logFile = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'gh-login.log';
        $this->pidFile = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'gh-login.pid';
    }

    public function isAvailable(): bool
    {
        return $this->binary !== null;
    }

    public function isAuthenticated(): bool
    {
        return $this->isAvailable() && $this->hasHostsToken();
    }

    /**
     * Khởi chạy `gh auth login --web` chạy nền và đọc mã xác nhận 1 lần (XXXX-XXXX).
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

        $deadline = microtime(true) + 8.0;
        $userCode = null;
        $verificationUri = 'https://github.com/login/device';

        while (microtime(true) < $deadline) {
            $content = is_file($this->logFile) ? (string) @file_get_contents($this->logFile) : '';
            if (preg_match('/\b([A-Z0-9]{4}-[A-Z0-9]{4})\b/', $content, $codeMatch) === 1) {
                $userCode = $codeMatch[1];
                if (preg_match('#https://github\.com/login/device\S*#', $content, $urlMatch) === 1) {
                    $verificationUri = rtrim($urlMatch[0], ".,)\r\n");
                }
                break;
            }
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
     * Kiểm tra quá trình `gh auth login --web` đang chạy nền đã hoàn tất xác nhận trên trình duyệt chưa.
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

    public function logout(): void
    {
        $this->cancelPending();
        if ($this->binary !== null && $this->hasHostsToken()) {
            $this->runGh(['auth', 'logout', '--hostname', 'github.com']);
        }
        $this->clearAuthConfig();
    }

    /**
     * Lấy thông tin người dùng hiện tại qua `gh api user` (không trả token).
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

    private function spawnUnix(): void
    {
        $bin = escapeshellarg((string) $this->binary);
        $cfg = escapeshellarg($this->configDir);
        $log = escapeshellarg($this->logFile);
        $pid = escapeshellarg($this->pidFile);

        // Chạy nền tách biệt stdin/stdout/stderr để PHP trả về ngay mã xác nhận 1 lần mà không bị nghẽn.
        $cmd = sprintf(
            'GH_CONFIG_DIR=%s GH_BROWSER=/bin/true BROWSER=/bin/true GH_PROMPT_DISABLED=0 sh -c %s',
            $cfg,
            escapeshellarg("printf '\\n' | {$bin} auth login --hostname github.com --git-protocol https --web --skip-ssh-key --insecure-storage >{$log} 2>&1 </dev/null & echo \$! >{$pid}"),
        );
        @exec($cmd);
        if (is_file($this->logFile)) {
            @chmod($this->logFile, 0600);
        }
    }

    private function spawnWindows(): void
    {
        $env = $this->ghEnv();
        $cmd = sprintf(
            'cmd /C "echo. | %s auth login --hostname github.com --git-protocol https --web --skip-ssh-key --insecure-storage > %s 2>&1"',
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
     * Chạy một lệnh `gh` trong thư mục chỉ định với cơ chế timeout và đọc an toàn trên Windows/Unix.
     *
     * @param list<string> $args
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    public function run(array $args, ?string $cwd = null, int $timeout = 30, ?string $tokenOverride = null): array
    {
        if ($this->binary === null) {
            return ['exitCode' => 127, 'stdout' => '', 'stderr' => 'gh not found'];
        }
        if ($cwd !== null && !is_dir($cwd)) {
            throw new GitHubException("Thư mục làm việc không tồn tại: {$cwd}", 400);
        }

        $env = $this->ghEnv();
        $env['LC_ALL'] = 'C';
        $env['NO_COLOR'] = '1';
        if ($tokenOverride !== null && $tokenOverride !== '') {
            $env['GH_TOKEN'] = $tokenOverride;
        }

        $useTempFiles = DIRECTORY_SEPARATOR === '\\';
        $outFile = $errFile = null;
        if ($useTempFiles) {
            $outFile = tempnam(sys_get_temp_dir(), 'gitgui_gh');
            $errFile = tempnam(sys_get_temp_dir(), 'gitgui_gh');
            if ($outFile === false || $errFile === false) {
                if ($outFile !== false) {
                    @unlink($outFile);
                }
                if ($errFile !== false) {
                    @unlink($errFile);
                }
                throw new GitHubException('Không tạo được tệp tạm để chạy GitHub CLI.', 500);
            }
            $spec = [
                0 => ['pipe', 'r'],
                1 => ['file', $outFile, 'w'],
                2 => ['file', $errFile, 'w'],
            ];
        } else {
            $spec = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
        }

        $command = array_merge([$this->binary], array_values($args));
        $proc = @proc_open($command, $spec, $pipes, $cwd, $env, ['bypass_shell' => true]);
        if (!is_resource($proc)) {
            if ($outFile !== null) {
                @unlink($outFile);
            }
            if ($errFile !== null) {
                @unlink($errFile);
            }
            return ['exitCode' => 1, 'stdout' => '', 'stderr' => 'Không chạy được gh'];
        }

        fclose($pipes[0]);
        $stdout = '';
        $stderr = '';
        if (!$useTempFiles) {
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
        }

        $deadline = microtime(true) + max(1, $timeout);
        $exitCode = -1;
        while (true) {
            if (!$useTempFiles) {
                $stdout .= (string) fread($pipes[1], 8192);
                $stderr .= (string) fread($pipes[2], 8192);
            }
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $exitCode = $status['exitcode'];
                break;
            }
            if (microtime(true) >= $deadline) {
                proc_terminate($proc, 9);
                if (!$useTempFiles) {
                    fclose($pipes[1]);
                    fclose($pipes[2]);
                }
                proc_close($proc);
                if ($outFile !== null) {
                    @unlink($outFile);
                }
                if ($errFile !== null) {
                    @unlink($errFile);
                }
                throw new GitHubException("Lệnh GitHub CLI vượt quá thời gian chờ ({$timeout} giây).", 504);
            }
            usleep(10_000);
        }

        if ($useTempFiles) {
            proc_close($proc);
            $stdout = (string) @file_get_contents($outFile);
            $stderr = (string) @file_get_contents($errFile);
            @unlink($outFile);
            @unlink($errFile);
        } else {
            stream_set_blocking($pipes[1], true);
            stream_set_blocking($pipes[2], true);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
        }

        return [
            'exitCode' => $exitCode,
            'stdout' => str_replace("\r\n", "\n", $stdout),
            'stderr' => str_replace("\r\n", "\n", $stderr),
        ];
    }

    /**
     * @param list<string> $args
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runGh(array $args): array
    {
        return $this->run($args);
    }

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
            return @posix_kill($pid, 0);
        }

        return is_dir('/proc/' . $pid);
    }

    private function readPid(): ?int
    {
        if (!is_file($this->pidFile)) {
            return null;
        }
        $raw = trim((string) @file_get_contents($this->pidFile));

        return ctype_digit($raw) ? (int) $raw : null;
    }

    private function hasHostsToken(): bool
    {
        $hostsFile = $this->configDir . DIRECTORY_SEPARATOR . 'hosts.yml';
        if (!is_file($hostsFile)) {
            return false;
        }
        $content = @file_get_contents($hostsFile);

        return is_string($content) && str_contains($content, 'oauth_token:');
    }

    private function cleanupLoginArtifacts(): void
    {
        @unlink($this->logFile);
        @unlink($this->pidFile);
    }

    private function clearAuthConfig(): void
    {
        @unlink($this->configDir . DIRECTORY_SEPARATOR . 'hosts.yml');
    }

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
     * @return array<string, string>
     */
    private function ghEnv(): array
    {
        $env = getenv();
        $result = is_array($env) ? array_filter($env, 'is_string') : [];
        $result['GH_CONFIG_DIR'] = $this->configDir;
        $result['GH_BROWSER'] = DIRECTORY_SEPARATOR === '\\' ? 'cmd /c exit 0' : '/bin/true';
        $result['BROWSER'] = $result['GH_BROWSER'];
        $result['GH_PROMPT_DISABLED'] = '1';

        return $result;
    }

    private static function locateBinary(): ?string
    {
        $pathEnv = getenv('PATH');
        if (!is_string($pathEnv) || $pathEnv === '') {
            return null;
        }
        $names = DIRECTORY_SEPARATOR === '\\' ? ['gh.exe', 'gh.cmd', 'gh'] : ['gh'];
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

        return null;
    }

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
