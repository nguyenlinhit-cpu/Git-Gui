<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: GitHubCliClient.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Đóng vai trò "người điều khiển công cụ dòng lệnh GitHub CLI (`gh`)" cho ứng dụng.
 *    - Nhờ tích hợp trực tiếp `gh`, người dùng có thể bấm 1 nút để đăng nhập trình duyệt
 *      (`gh auth login --web`) mà KHÔNG cần tự tạo GitHub OAuth App hay cấu hình Client ID.
 *    - Giữ toàn bộ cấu hình đăng nhập của `gh` trong thư mục riêng của ứng dụng
 *      (`GH_CONFIG_DIR=<stateDir>/gh`) để KHÔNG đụng chạm hay ghi đè tài khoản `gh` cá nhân
 *      mà người dùng đang dùng ở terminal.
 *    - Cung cấp các hàm gọi API qua `gh api ...`, đọc OAuth token nội bộ (`gh auth token`),
 *      tải dữ liệu nhị phân ZIP, và quản lý tiến trình đăng nhập chạy nền trên cả Linux/macOS và Windows.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được sử dụng bởi: `AuthenticateGitHub`, `CreateGitHubRepository`,
 *      `GetGitHubRepositoryOptions`, `ListGitHubRepositories`, `ReadGitHubRepository`,
 *      `ResolveGitHubPushTarget`, `Repository\RepositoryAccess`, và nhóm `Repositories\*`.
 *    - Gọi tới:
 *      + Chương trình thực thi `gh` (tìm trong biến `PATH` hoặc biến `GIT_GUI_BUNDLED_GH`)
 *        thông qua `proc_open` / `exec`.
 *      + Hệ điều hành: `posix_kill` / `kill` / `/proc/<pid>` (Unix) hoặc `cmd` / `tasklist` / `taskkill` (Windows).
 *      + `GitHubException`: báo lỗi khi thiếu `gh` (501), bị từ chối (403), hết hạn (410), lỗi gọi API (502)...
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Khi `startWebLogin()` chạy: khởi tạo `gh auth login --web` ở chế độ chạy nền (chặn `gh` tự mở
 *      trình duyệt bằng `GH_BROWSER=true` để giao diện web tự hiển thị mã), lưu PID và log ra tệp tạm,
 *      rồi chờ tối đa 8 giây để đọc mã 1 lần dạng `XXXX-XXXX`.
 *    - Khi `pollWebLogin()` chạy: kiểm tra tệp `gh/hosts.yml` đã có `oauth_token:` chưa; có rồi thì
 *      lấy hồ sơ user qua `gh api user` và dọn tệp tạm; chưa có mà tiến trình vẫn sống thì trả `pending`.
 *    - Mọi lệnh gọi sau đó (`fetchUserRepos`, `apiGetJson`, `apiGetRaw`, `readAuthToken`, `logout`)
 *      đều chạy `gh` với `GH_CONFIG_DIR` cô lập hoàn toàn.
 * ============================================================================
 */

namespace App\GitHub\Api;

use App\GitHub\GitHubException;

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

    /**
     * Chức năng: Khởi tạo trình điều khiển GitHub CLI, tự tìm đường dẫn tệp thực thi `gh` và chuẩn bị các đường dẫn thư mục/tệp trạng thái riêng.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$binary` (đường dẫn `gh` chỉ định sẵn hoặc `null` để tự tìm), `$stateDir` (thư mục lưu trạng thái riêng hoặc `null` để dùng mặc định).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `GitHubCliClient`).
     * Gọi đến đâu: `self::locateBinary()`, `self::defaultStateDir()`.
     * Cách hoạt động:
     *   - Bước 1: Xác định đường dẫn tệp chạy `gh` (ưu tiên tham số truyền vào, không thì tự quét `PATH` và `GIT_GUI_BUNDLED_GH`).
     *   - Bước 2: Thiết lập thư mục cấu hình cô lập `<base>/gh`, tệp log tạm `<base>/gh-login.log`, và tệp lưu PID `<base>/gh-login.pid`.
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
     * Chức năng: Cho biết máy hiện tại có sẵn công cụ GitHub CLI (`gh`) để sử dụng hay không.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: `true` nếu đã tìm thấy tệp thực thi `gh`, ngược lại `false`.
     * Gọi đến đâu: Không gọi hàm ngoài.
     * Cách hoạt động:
     *   - Kiểm tra thuộc tính `$this->binary !== null`.
     */
    public function isAvailable(): bool
    {
        return $this->binary !== null;
    }

    /**
     * Chức năng: Trả về đường dẫn đầy đủ của tệp thực thi `gh` đã tìm thấy (nếu có).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Chuỗi đường dẫn tuyệt đối tới `gh`, hoặc `null` nếu không tìm thấy.
     * Gọi đến đâu: Không gọi hàm ngoài.
     * Cách hoạt động:
     *   - Trả thẳng thuộc tính `$this->binary`.
     */
    public function binaryPath(): ?string
    {
        return $this->binary;
    }

    /**
     * Chức năng: Khởi chạy `gh auth login --web` ở chế độ chạy nền và đọc mã xác nhận 1 lần (`XXXX-XXXX`) để hiển thị lên giao diện web.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng gồm `userCode` (mã 8 ký tự có gạch nối), `verificationUri`, `expiresIn` (900 giây), `interval` (5 giây).
     * Gọi đến đâu: `$this->cancelPending()`, `$this->clearAuthConfig()`, `$this->ensureDirs()`,
     *   `$this->spawnWindows()` / `$this->spawnUnix()`, `$this->isLoginProcessRunning()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra máy có `gh` không (không thì báo lỗi 501), dừng phiên đăng nhập cũ, xóa `hosts.yml` cũ và đảm bảo thư mục cấu hình tồn tại.
     *   - Bước 2: Khởi chạy tiến trình `gh auth login --web` chạy nền theo đúng hệ điều hành (Windows hay Unix).
     *   - Bước 3: Lặp tối đa 8 giây (mỗi 0.1 giây đọc tệp log một lần) để bắt mã dạng `XXXX-XXXX` và đường dẫn `https://github.com/login/device`.
     *   - Bước 4: Nếu quá 8 giây hoặc tiến trình tắt sớm mà không có mã -> hủy tiến trình và ném lỗi 502 kèm nội dung log; ngược lại trả mã cho giao diện.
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
     * Chức năng: Kiểm tra quá trình `gh auth login --web` đang chạy nền đã hoàn tất xác nhận trên trình duyệt hay chưa.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: `['status' => 'pending']` nếu vẫn đang chờ, hoặc `['status' => 'authorized', 'user' => ...]` nếu đã đăng nhập xong.
     * Gọi đến đâu: `$this->hasHostsToken()`, `$this->fetchAuthenticatedUser()`, `$this->cleanupLoginArtifacts()`, `$this->isLoginProcessRunning()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra tệp `hosts.yml` đã chứa `oauth_token:` chưa; nếu có rồi thì gọi `fetchAuthenticatedUser()`, dọn tệp log/pid và báo `authorized`.
     *   - Bước 2: Nếu chưa có token nhưng tiến trình `gh` vẫn đang chạy -> trả về `pending`.
     *   - Bước 3: Nếu tiến trình đã dừng, kiểm tra lại `hasHostsToken()` lần cuối (tránh tình huống vừa ghi xong tệp ngay khoảnh khắc tiến trình thoát).
     *   - Bước 4: Nếu vẫn chưa có token, đọc log tạm để phân biệt lỗi người dùng từ chối (403), mã hết hạn (410), hoặc dừng bất thường (400).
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
     * Chức năng: Dừng cưỡng bức tiến trình `gh auth login --web` đang chạy nền (nếu có) và dọn sạch tệp log/PID tạm.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị (dừng tiến trình và xóa tệp tạm).
     * Gọi đến đâu: `$this->readPid()`, `taskkill` (Windows) / `posix_kill` hoặc `kill -TERM` (Unix), `$this->cleanupLoginArtifacts()`.
     * Cách hoạt động:
     *   - Bước 1: Đọc mã tiến trình (PID) từ tệp tạm; nếu hợp lệ thì gửi tín hiệu dừng tương ứng với hệ điều hành (Windows dùng `taskkill /T /F`, Unix dùng `SIGTERM`).
     *   - Bước 2: Xóa tệp log và tệp PID tạm.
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
     * Chức năng: Đăng xuất hoàn toàn khỏi phiên GitHub CLI cô lập của ứng dụng và xóa tệp cấu hình `hosts.yml`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị.
     * Gọi đến đâu: `$this->cancelPending()`, `$this->hasHostsToken()`, `$this->runGh(['auth', 'logout', ...])`, `$this->clearAuthConfig()`.
     * Cách hoạt động:
     *   - Bước 1: Dừng tiến trình đăng nhập nền nếu còn.
     *   - Bước 2: Nếu máy có `gh` và đang có token trong `hosts.yml` thì chạy `gh auth logout --hostname github.com`.
     *   - Bước 3: Xóa hẳn tệp `hosts.yml` trong thư mục cấu hình riêng của ứng dụng.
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
     * Chức năng: Lấy thông tin hồ sơ người dùng đang đăng nhập qua `gh api user` (và tự thử lấy thêm email chính nếu email công khai trống).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng hồ sơ gồm `login`, `name`, `email`, `avatarUrl`, `profileUrl` (không chứa token).
     * Gọi đến đâu: `$this->runGh(['api', 'user'])`, `$this->tryFetchPrimaryEmail()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Chạy lệnh `gh api user` và kiểm tra mã thoát (khác 0 -> lỗi 502).
     *   - Bước 2: Giải mã JSON, kiểm tra có `login`; nếu `email` trống thì gọi thêm `tryFetchPrimaryEmail()`.
     *   - Bước 3: Chuẩn hóa và trả về mảng thông tin tài khoản.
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
     * Chức năng: Lấy danh sách repository của tài khoản và repository cộng tác/tổ chức thông qua `gh api`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$perPage` (số repo tối đa, tự kẹp trong `[1, 100]`, mặc định 100).
     *   - Đầu ra: Danh sách các mảng bản ghi repo thô từ GitHub API.
     * Gọi đến đâu: `$this->runGh(['api', 'user/repos?...'])`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Chạy `gh api user/repos?affiliation=...&sort=updated&direction=desc&per_page=<limit>`.
     *   - Bước 2: Nếu thất bại hoặc JSON trả về không phải danh sách hợp lệ thì ném lỗi 502; ngược lại lọc giữ các mục là mảng và trả về.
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
     * Chức năng: Gọi một endpoint GET bất kỳ trên GitHub REST API thông qua lệnh `gh api <endpoint>` và giải mã JSON.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$endpoint` (đường dẫn API, ví dụ `repos/owner/repo/branches`).
     *   - Đầu ra: Mảng JSON đã giải mã.
     * Gọi đến đâu: `$this->runGh(['api', $cleanEndpoint])`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Cắt dấu `/` đầu và chạy `gh api`.
     *   - Bước 2: Nếu lệnh lỗi, kiểm tra `stderr` để nhận diện lỗi 404 (Not Found), 401 (Bad credentials) hay lỗi chung (502).
     *   - Bước 3: Giải mã JSON sang mảng và trả về.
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
     * Chức năng: Đọc OAuth token nội bộ từ phiên GitHub CLI (`gh auth token`) để backend phục vụ `git clone`, `git push`, tạo repo hoặc tải ZIP (tuyệt đối không trả ra frontend).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Chuỗi OAuth token thật, hoặc `null` nếu không có `gh` / chưa đăng nhập.
     * Gọi đến đâu: `$this->runGh(['auth', 'token', '--hostname', 'github.com'])`.
     * Cách hoạt động:
     *   - Bước 1: Nếu không có `gh` thì trả `null`.
     *   - Bước 2: Chạy `gh auth token --hostname github.com`; nếu thành công và không rỗng thì trả về chuỗi token.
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
     * Chức năng: Tải dữ liệu nhị phân thô (ví dụ tệp nén zipball của một nhánh) qua `gh api`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$endpoint` (ví dụ `repos/owner/repo/zipball/main`).
     *   - Đầu ra: Chuỗi byte nhị phân nhận từ `stdout` của lệnh `gh`.
     * Gọi đến đâu: `$this->runGh(['api', $cleanEndpoint])`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Chạy `gh api <endpoint>`.
     *   - Bước 2: Nếu lệnh lỗi thì phân loại lỗi 404 / 401 / 502; nếu nội dung rỗng thì báo lỗi 502; ngược lại trả nguyên chuỗi byte.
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
     * Chức năng: Thử lấy email chính đã xác minh từ `gh api user/emails` khi email công khai của tài khoản bị ẩn.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Chuỗi email chính đã xác minh, hoặc email xác minh đầu tiên, hoặc `null` nếu không lấy được.
     * Gọi đến đâu: `$this->runGh(['api', 'user/emails'])`.
     * Cách hoạt động:
     *   - Gọi `gh api user/emails`, duyệt mảng kết quả để chọn email có cả `primary` và `verified` (dự phòng email `verified` đầu tiên).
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
     * Chức năng: Khởi chạy `gh auth login --web` ở chế độ chạy nền trên hệ điều hành Linux / macOS.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị (tạo tiến trình nền, ghi log ra `$this->logFile` và PID ra `$this->pidFile`).
     * Gọi đến đâu: `self::noopBrowser()`, `escapeshellarg()`, `exec()`, `chmod()`.
     * Cách hoạt động:
     *   - Bước 1: Dùng `GH_CONFIG_DIR` riêng và đặt `GH_BROWSER`/`BROWSER` thành lệnh rỗng (`/bin/true`) để `gh` không tự mở cửa sổ trình duyệt phía máy chủ.
     *   - Bước 2: Gửi phím Enter (`printf '\n'`) tự động xác nhận bước "Press Enter to open github.com", chạy `gh auth login ... --insecure-storage` (lưu `hosts.yml` trực tiếp để không kẹt keyring), chuyển hướng output ra `$this->logFile` và ghi PID (`$!`) ra `$this->pidFile`.
     *   - Bước 3: Đặt quyền tệp log là `0600` để đảm bảo riêng tư.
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
     * Chức năng: Khởi chạy `gh auth login --web` ở chế độ chạy nền trên hệ điều hành Windows.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị (tạo tiến trình `cmd /C ...`, ghi log ra `$this->logFile` và PID ra `$this->pidFile`).
     * Gọi đến đâu: `$this->ghEnv()`, `proc_open()`, `proc_get_status()`, `file_put_contents()`.
     * Cách hoạt động:
     *   - Bước 1: Gửi `echo.` vào `gh auth login --web ... --insecure-storage`, chuyển hướng stdout/stderr ra `$this->logFile`.
     *   - Bước 2: Mở tiến trình qua `proc_open()` với môi trường cô lập `$this->ghEnv()`, đóng pipe đầu vào ngay để không treo, rồi lưu PID của tiến trình xuống `$this->pidFile`.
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
     * Chức năng: Chạy đồng bộ một lệnh `gh` với danh sách tham số (không đi qua shell để tránh lỗi tiêm lệnh) và thu về mã thoát, `stdout`, `stderr`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$args` (danh sách tham số truyền cho `gh`, ví dụ `['api', 'user']`).
     *   - Đầu ra: Mảng `['exitCode' => int, 'stdout' => string, 'stderr' => string]`.
     * Gọi đến đâu: `$this->ghEnv()`, `proc_open()`, `stream_get_contents()`, `proc_close()`.
     * Cách hoạt động:
     *   - Bước 1: Nếu không có tệp thực thi `gh` thì trả mã 127 ngay.
     *   - Bước 2: Truyền mảng lệnh trực tiếp vào `proc_open()` cùng môi trường cô lập `$this->ghEnv()`, đóng stdin ngay để `gh` không bao giờ chờ nhập tay.
     *   - Bước 3: Đọc toàn bộ `stdout` và `stderr`, đóng các pipe và lấy mã thoát qua `proc_close()`.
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
     * Chức năng: Kiểm tra tiến trình đăng nhập `gh` chạy nền (theo PID đã lưu) hiện có còn sống hay đã kết thúc.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: `true` nếu tiến trình vẫn đang chạy, `false` nếu đã tắt hoặc không có PID.
     * Gọi đến đâu: `$this->readPid()`, `tasklist` (Windows), `posix_kill($pid, 0)` hoặc `is_dir('/proc/' . $pid)` (Unix).
     * Cách hoạt động:
     *   - Đọc PID; trên Windows hỏi `tasklist /FI "PID eq ..."`; trên Unix gửi tín hiệu kiểm tra `0` qua `posix_kill` (hoặc kiểm tra thư mục `/proc/<pid>`).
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
     * Chức năng: Đọc mã số tiến trình (PID) từ tệp tạm `gh-login.pid`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Số nguyên PID nếu tệp tồn tại và chỉ gồm chữ số; ngược lại trả `null`.
     * Gọi đến đâu: `is_file()`, `file_get_contents()`, `ctype_digit()`.
     * Cách hoạt động:
     *   - Đọc tệp PID, cắt khoảng trắng và xác minh toàn bộ là chữ số trước khi ép kiểu sang `int`.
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
     * Chức năng: Kiểm tra xem `gh` đã hoàn tất đăng nhập và ghi `oauth_token:` vào tệp `hosts.yml` trong thư mục cấu hình cô lập chưa.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: `true` nếu tệp `hosts.yml` tồn tại và chứa chuỗi `'oauth_token:'`, ngược lại `false`.
     * Gọi đến đâu: `is_file()`, `file_get_contents()`, `str_contains()`.
     * Cách hoạt động:
     *   - Đọc nội dung `<configDir>/hosts.yml` và kiểm tra sự xuất hiện của khóa `oauth_token:`.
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
     * Chức năng: Xóa hai tệp tạm sinh ra trong quá trình đăng nhập trình duyệt (`gh-login.log` và `gh-login.pid`).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị.
     * Gọi đến đâu: `unlink()`.
     * Cách hoạt động:
     *   - Gọi `@unlink()` lặng lẽ trên cả tệp log và tệp PID.
     */
    private function cleanupLoginArtifacts(): void
    {
        @unlink($this->logFile);
        @unlink($this->pidFile);
    }

    /**
     * Chức năng: Xóa tệp lưu chứng thực `hosts.yml` của GitHub CLI trong thư mục riêng của ứng dụng.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị.
     * Gọi đến đâu: `unlink()`.
     * Cách hoạt động:
     *   - Xóa `<configDir>/hosts.yml` để đảm bảo bắt đầu phiên mới sạch sẽ hoặc đăng xuất triệt để.
     */
    private function clearAuthConfig(): void
    {
        @unlink($this->configDir . DIRECTORY_SEPARATOR . 'hosts.yml');
    }

    /**
     * Chức năng: Đảm bảo thư mục cấu hình cô lập cho `gh` đã tồn tại và có quyền truy cập riêng tư `0700` trên Unix.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị.
     * Gọi đến đâu: `is_dir()`, `mkdir()`, `chmod()`.
     * Cách hoạt động:
     *   - Tạo đệ quy `$this->configDir` nếu chưa có và đặt quyền `0700` cho cả thư mục cha lẫn thư mục `gh` trên Linux/macOS.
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
     * Chức năng: Xây dựng bảng biến môi trường riêng cho mọi lệnh `gh` để cô lập cấu hình, tắt hỏi tương tác và ngăn tự mở trình duyệt.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng biến môi trường `array<string, string>` truyền vào `proc_open()`.
     * Gọi đến đâu: `getenv()`, `self::noopBrowser()`.
     * Cách hoạt động:
     *   - Bước 1: Sao chép các biến môi trường hiện có của hệ thống.
     *   - Bước 2: Ghi đè `GH_CONFIG_DIR` trỏ vào thư mục riêng của ứng dụng, đặt `GH_BROWSER`/`BROWSER` thành lệnh rỗng và bật `GH_PROMPT_DISABLED=1`.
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
     * Chức năng: Trả về một lệnh "không làm gì cả" dùng làm trình duyệt giả (`GH_BROWSER`) để ngăn `gh` tự bật tab trình duyệt trên máy chạy backend.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: `'cmd /c exit 0'` trên Windows, hoặc `'/bin/true'` / `'true'` trên Linux/macOS.
     * Gọi đến đâu: `is_executable()`.
     * Cách hoạt động:
     *   - Chọn lệnh thoát ngay với mã 0 tùy theo hệ điều hành hiện tại.
     */
    private static function noopBrowser(): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return 'cmd /c exit 0';
        }

        return is_executable('/bin/true') ? '/bin/true' : 'true';
    }

    /**
     * Chức năng: Tự động tìm tệp thực thi GitHub CLI (`gh`) trong biến `PATH` của hệ thống hoặc bản đi kèm qua biến `GIT_GUI_BUNDLED_GH`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (đọc biến môi trường `PATH` và `GIT_GUI_BUNDLED_GH`).
     *   - Đầu ra: Đường dẫn tệp thực thi `gh` hợp lệ đầu tiên tìm thấy, hoặc `null` nếu máy chưa cài.
     * Gọi đến đâu: `getenv()`, `is_file()`, `is_executable()`.
     * Cách hoạt động:
     *   - Bước 1: Tách `PATH` thành từng thư mục và dò các tên tệp hợp lệ (`gh.exe`/`gh.cmd`/`gh` trên Windows, `gh` trên Unix).
     *   - Bước 2: Nếu không thấy trong `PATH`, kiểm tra tiếp đường dẫn tệp `gh` đóng gói kèm ứng dụng qua biến `GIT_GUI_BUNDLED_GH`.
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
     * Chức năng: Xác định thư mục mặc định lưu trạng thái ứng dụng Git GUI (`<config-dir>/git-gui`) nằm ngoài thư mục repo.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (đọc biến môi trường `XDG_CONFIG_HOME`, `HOME`, `USERPROFILE`).
     *   - Đầu ra: Đường dẫn tuyệt đối của thư mục trạng thái mặc định.
     * Gọi đến đâu: `getenv()`, `sys_get_temp_dir()`.
     * Cách hoạt động:
     *   - Ưu tiên `XDG_CONFIG_HOME`, kế đến `HOME/.config` (hoặc `USERPROFILE/.config`), cuối cùng mới dùng thư mục tạm hệ thống, rồi nối thêm `/git-gui`.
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
