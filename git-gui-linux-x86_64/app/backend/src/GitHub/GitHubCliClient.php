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

    public function binaryPath(): ?string
    {
        return $this->binary;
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

    /**
     * Lấy danh sách repository của tài khoản và repository cộng tác bằng `gh api`.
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
     * Gọi một endpoint GET trên GitHub API qua `gh api`.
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
     * Đọc OAuth token nội bộ từ GitHub CLI để phục vụ git clone / tải ZIP repo private (không trả ra frontend).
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
     * Tải dữ liệu nhị phân (ví dụ zipball của nhánh) qua `gh api`.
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
     * @param list<string> $args
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runGh(array $args): array
    {
        if ($this->binary === null) {
            return ['exitCode' => 127, 'stdout' => '', 'stderr' => 'gh not found'];
        }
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
        $result['GH_BROWSER'] = self::noopBrowser();
        $result['BROWSER'] = $result['GH_BROWSER'];
        $result['GH_PROMPT_DISABLED'] = '1';

        return $result;
    }

    private static function noopBrowser(): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return 'cmd /c exit 0';
        }

        return is_executable('/bin/true') ? '/bin/true' : 'true';
    }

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

        $bundled = getenv('GIT_GUI_BUNDLED_GH');
        if (is_string($bundled)) {
            $bundled = trim($bundled);
            if ($bundled !== '' && is_file($bundled) && (DIRECTORY_SEPARATOR === '\\' || is_executable($bundled))) {
                return $bundled;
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
