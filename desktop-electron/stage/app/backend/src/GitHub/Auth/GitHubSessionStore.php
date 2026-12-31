<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: GitHubSessionStore.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Đóng vai trò "két sắt lưu phiên đăng nhập GitHub" trên máy tính cá nhân
 *      (nằm ngoài thư mục dự án, thường ở `~/.config/git-gui/`, chỉ chủ sở hữu
 *      tài khoản hệ điều hành mới đọc/ghi được nhờ quyền tệp `0600`).
 *    - Quản lý 2 tệp JSON riêng biệt:
 *      (a) `github-session.json`: lưu token (hoặc dấu hiệu `'gh-cli'`), thông tin
 *          tài khoản (`login`, `name`, `email`, `avatarUrl`, `profileUrl`) và thời điểm đăng nhập.
 *      (b) `github-device.json`: lưu tạm phiên đăng nhập trình duyệt đang chờ xác nhận
 *          (mã 8 ký tự, hạn dùng, chu kỳ hỏi lại) và ghi nhớ OAuth Client ID nếu người dùng từng nhập.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được sử dụng bởi hầu hết các dịch vụ trong `App\GitHub\*`:
 *      `AuthenticateGitHub`, `ListGitHubRepositories`, `ReadGitHubRepository`,
 *      `CreateGitHubRepository`, `GetGitHubRepositoryOptions`, `ResolveGitHubPushTarget`,
 *      `Repository\RepositoryAccess`, `Repositories\CloneGitHubRepository`,
 *      `Repositories\ListGitHubRepositories`, `Repositories\PublishGitHubRepository`.
 *    - Gọi tới: các hàm thao tác hệ thống tệp của PHP (`file_get_contents`, `file_put_contents`,
 *      `rename`, `unlink`, `chmod`, `mkdir`, `json_encode`, `json_decode`) và ném `GitHubException` khi ghi/xóa lỗi.
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Đọc dữ liệu bằng `readJson()` (an toàn, trả `null` nếu tệp chưa tồn tại hoặc hỏng JSON).
 *    - Ghi dữ liệu bằng `writeJson()` theo kỹ thuật "ghi ra tệp tạm rồi đổi tên (atomic rename)"
 *      và đặt quyền `0600` trên Unix để tránh hỏng tệp hoặc lộ token.
 *    - Tách riêng `loadPublic()` (không bao giờ trả token ra giao diện) và `loadToken()` (chỉ dùng nội bộ backend).
 * ============================================================================
 */

namespace App\GitHub\Auth;

use App\GitHub\GitHubException;

/**
 * Lưu và xóa phiên đăng nhập GitHub + trạng thái Device Flow ngoài thư mục repo (quyền 0600).
 */
final class GitHubSessionStore
{
    private readonly string $filePath;
    private readonly string $deviceFilePath;

    /**
     * Chức năng: Khởi tạo bộ lưu phiên GitHub và xác định đường dẫn hai tệp JSON (`github-session.json` và `github-device.json`).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$filePath` (đường dẫn tệp phiên tùy chọn; nếu `null` sẽ tự lấy thư mục cấu hình mặc định của người dùng).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `GitHubSessionStore`).
     * Gọi đến đâu: `self::defaultPath()`.
     * Cách hoạt động:
     *   - Bước 1: Dùng `$filePath` truyền vào hoặc gọi `self::defaultPath()`.
     *   - Bước 2: Đặt tệp `github-device.json` nằm cùng thư mục cha với `$this->filePath`.
     */
    public function __construct(?string $filePath = null)
    {
        $this->filePath = $filePath ?? self::defaultPath();
        $this->deviceFilePath = dirname($this->filePath) . DIRECTORY_SEPARATOR . 'github-device.json';
    }

    /**
     * Chức năng: Trả về đường dẫn đầy đủ của tệp phiên chính (`github-session.json`).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Chuỗi đường dẫn tệp phiên (thường dùng để các class khác biết thư mục cha đặt cấu hình `gh`).
     * Gọi đến đâu: Không gọi hàm ngoài.
     * Cách hoạt động:
     *   - Trả thẳng thuộc tính `$this->filePath`.
     */
    public function path(): string
    {
        return $this->filePath;
    }

    /**
     * Chức năng: Đọc thông tin phiên đăng nhập an toàn để gửi lên giao diện (tuyệt đối không bao gồm token bí mật).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng gồm `user` (`login`, `name`, `email`, `avatarUrl`, `profileUrl`) và `loggedInAt`, hoặc `null` nếu chưa đăng nhập / dữ liệu không hợp lệ.
     * Gọi đến đâu: `$this->readJson()`.
     * Cách hoạt động:
     *   - Bước 1: Đọc JSON từ tệp phiên chính; nếu thiếu `user`, thiếu `token`, hoặc thiếu `login` thì coi như chưa đăng nhập (`null`).
     *   - Bước 2: Chuẩn hóa các trường hồ sơ (nếu thiếu `name` thì dùng `login`, nếu thiếu `profileUrl` thì tự ghép link `https://github.com/<login>`).
     *   - Bước 3: Chỉ trả phần thông tin công khai và mốc thời gian đăng nhập.
     *
     * @return array{user: array{login: string, name: string, email: ?string, avatarUrl: string, profileUrl: string}, loggedInAt: string}|null
     */
    public function loadPublic(): ?array
    {
        $data = $this->readJson($this->filePath);
        if ($data === null || !is_array($data['user'] ?? null) || !is_string($data['token'] ?? null) || $data['token'] === '') {
            return null;
        }
        $u = $data['user'];
        $login = is_string($u['login'] ?? null) ? $u['login'] : '';
        if ($login === '') {
            return null;
        }

        return [
            'user' => [
                'login' => $login,
                'name' => is_string($u['name'] ?? null) && $u['name'] !== '' ? $u['name'] : $login,
                'email' => is_string($u['email'] ?? null) && $u['email'] !== '' ? $u['email'] : null,
                'avatarUrl' => is_string($u['avatarUrl'] ?? null) ? $u['avatarUrl'] : '',
                'profileUrl' => is_string($u['profileUrl'] ?? null) ? $u['profileUrl'] : ('https://github.com/' . rawurlencode($login)),
            ],
            'loggedInAt' => is_string($data['loggedInAt'] ?? null) ? $data['loggedInAt'] : '',
        ];
    }

    /**
     * Chức năng: Đọc token bí mật (hoặc chuỗi đánh dấu `'gh-cli'`) chỉ dùng ở phía backend để gọi API GitHub.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Chuỗi token (đã cắt khoảng trắng), hoặc `null` nếu chưa đăng nhập.
     * Gọi đến đâu: `$this->readJson()`.
     * Cách hoạt động:
     *   - Bước 1: Đọc JSON từ tệp phiên chính.
     *   - Bước 2: Kiểm tra khóa `token` có phải chuỗi khác rỗng không; có thì trả về, không thì trả `null`.
     */
    public function loadToken(): ?string
    {
        $data = $this->readJson($this->filePath);
        if ($data === null || !is_string($data['token'] ?? null)) {
            return null;
        }
        $token = trim($data['token']);

        return $token !== '' ? $token : null;
    }

    /**
     * Chức năng: Lưu phiên đăng nhập mới (token, thông tin tài khoản, thời điểm đăng nhập) xuống tệp phiên chính.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token` (token thật hoặc `'gh-cli'`), `$user` (hồ sơ tài khoản), `$loggedInAt` (thời điểm ISO-8601).
     *   - Đầu ra: Không trả về giá trị (ghi dữ liệu ra tệp trên đĩa).
     * Gọi đến đâu: `$this->writeJson()`.
     * Cách hoạt động:
     *   - Đóng gói 3 trường vào mảng rồi ghi an toàn xuống `$this->filePath` bằng `writeJson()`.
     *
     * @param array{login: string, name: string, email: ?string, avatarUrl: string, profileUrl: string} $user
     */
    public function save(string $token, array $user, string $loggedInAt): void
    {
        $this->writeJson($this->filePath, [
            'token' => $token,
            'user' => $user,
            'loggedInAt' => $loggedInAt,
        ]);
    }

    /**
     * Chức năng: Xóa tệp phiên đăng nhập chính khi người dùng đăng xuất.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị (xóa tệp trên đĩa).
     * Gọi đến đâu: `$this->removeFile()`.
     * Cách hoạt động:
     *   - Gọi `removeFile()` trên `$this->filePath`, ném lỗi 500 nếu hệ điều hành không cho xóa.
     */
    public function clear(): void
    {
        $this->removeFile($this->filePath, 'Không thể xóa tệp phiên GitHub khi đăng xuất.');
    }

    /**
     * Chức năng: Đọc GitHub OAuth Client ID đã được ghi nhớ từ lần đăng nhập trình duyệt trước đó.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Chuỗi Client ID đã lưu, hoặc `null` nếu chưa từng lưu.
     * Gọi đến đâu: `$this->readJson()`.
     * Cách hoạt động:
     *   - Đọc tệp `github-device.json`, lấy khóa `clientId`, cắt khoảng trắng và trả về nếu khác rỗng.
     */
    public function loadSavedClientId(): ?string
    {
        $data = $this->readJson($this->deviceFilePath);
        if ($data === null || !is_string($data['clientId'] ?? null)) {
            return null;
        }
        $id = trim($data['clientId']);

        return $id !== '' ? $id : null;
    }

    /**
     * Chức năng: Đọc trạng thái phiên đăng nhập trình duyệt đang chờ xác nhận (Device Flow hoặc `gh-cli`).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng thông tin phiên đang chờ (`mode`, `clientId`, `deviceCode`, `userCode`, `verificationUri`, `expiresAt`, `interval`, `syncIdentity`) hoặc `null`.
     * Gọi đến đâu: `$this->readJson()`.
     * Cách hoạt động:
     *   - Bước 1: Đọc khóa `pending` từ `github-device.json`.
     *   - Bước 2: Kiểm tra đủ các trường bắt buộc (`userCode`, `verificationUri`, `expiresAt`); nếu chế độ `oauth` thì bắt buộc thêm `clientId` và `deviceCode`.
     *   - Bước 3: Chuẩn hóa kiểu dữ liệu (đảm bảo `interval >= 5` giây) và trả về.
     *
     * @return array{mode: string, clientId: string, deviceCode: string, userCode: string, verificationUri: string, expiresAt: int, interval: int, syncIdentity: bool}|null
     */
    public function loadPendingDevice(): ?array
    {
        $data = $this->readJson($this->deviceFilePath);
        if ($data === null || !is_array($data['pending'] ?? null)) {
            return null;
        }
        $p = $data['pending'];
        $mode = is_string($p['mode'] ?? null) && $p['mode'] !== '' ? $p['mode'] : 'oauth';
        if (
            !is_string($p['userCode'] ?? null) || $p['userCode'] === '' ||
            !is_string($p['verificationUri'] ?? null) || $p['verificationUri'] === '' ||
            !is_int($p['expiresAt'] ?? null)
        ) {
            return null;
        }
        // Riêng luồng OAuth trực tiếp bắt buộc phải có clientId và deviceCode để gọi API poll token.
        if ($mode === 'oauth' && (!is_string($p['clientId'] ?? null) || $p['clientId'] === '' || !is_string($p['deviceCode'] ?? null) || $p['deviceCode'] === '')) {
            return null;
        }

        return [
            'mode' => $mode,
            'clientId' => is_string($p['clientId'] ?? null) ? $p['clientId'] : '',
            'deviceCode' => is_string($p['deviceCode'] ?? null) ? $p['deviceCode'] : '',
            'userCode' => $p['userCode'],
            'verificationUri' => $p['verificationUri'],
            'expiresAt' => $p['expiresAt'],
            'interval' => max(5, (int) ($p['interval'] ?? 5)),
            'syncIdentity' => (bool) ($p['syncIdentity'] ?? false),
        ];
    }

    /**
     * Chức năng: Lưu trạng thái phiên đăng nhập trình duyệt đang chờ xuống tệp `github-device.json` và giữ lại (hoặc cập nhật) Client ID.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$pending` (dữ liệu phiên đang chờ), `$rememberClientId` (Client ID mới muốn nhớ, tùy chọn).
     *   - Đầu ra: Không trả về giá trị (ghi dữ liệu ra tệp trên đĩa).
     * Gọi đến đâu: `$this->loadSavedClientId()`, `$this->writeJson()`.
     * Cách hoạt động:
     *   - Bước 1: Ưu tiên dùng `$rememberClientId` mới; nếu không truyền thì giữ lại Client ID đã lưu trước đó.
     *   - Bước 2: Gộp `pending` và `clientId` (nếu có) rồi ghi xuống `$this->deviceFilePath`.
     *
     * @param array{mode: string, clientId: string, deviceCode: string, userCode: string, verificationUri: string, expiresAt: int, interval: int, syncIdentity: bool} $pending
     */
    public function savePendingDevice(array $pending, ?string $rememberClientId = null): void
    {
        $existingClientId = $rememberClientId ?? $this->loadSavedClientId();
        $payload = ['pending' => $pending];
        if ($existingClientId !== null && $existingClientId !== '') {
            $payload['clientId'] = $existingClientId;
        }
        $this->writeJson($this->deviceFilePath, $payload);
    }

    /**
     * Chức năng: Xóa trạng thái phiên chờ xác nhận trình duyệt nhưng vẫn giữ lại Client ID đã lưu (nếu có) cho lần sau đỡ phải nhập lại.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Không trả về giá trị (cập nhật hoặc xóa tệp `github-device.json`).
     * Gọi đến đâu: `$this->loadSavedClientId()`, `$this->removeFile()`, `$this->writeJson()`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra xem có Client ID nào từng lưu không.
     *   - Bước 2: Nếu không có thì xóa hẳn tệp `github-device.json`; nếu có thì ghi đè tệp chỉ giữ lại khóa `clientId`.
     */
    public function clearPendingDevice(): void
    {
        $savedClientId = $this->loadSavedClientId();
        if ($savedClientId === null) {
            $this->removeFile($this->deviceFilePath, 'Không thể xóa trạng thái xác nhận GitHub.');
            return;
        }
        $this->writeJson($this->deviceFilePath, ['clientId' => $savedClientId]);
    }

    /**
     * Chức năng: Đọc và giải mã một tệp JSON một cách an toàn (không làm sập chương trình khi tệp vắng mặt hoặc hỏng).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (đường dẫn tệp JSON cần đọc).
     *   - Đầu ra: Mảng dữ liệu đã giải mã, hoặc `null` nếu tệp không tồn tại / rỗng / không phải JSON mảng hợp lệ.
     * Gọi đến đâu: Các hàm chuẩn PHP `is_file()`, `file_get_contents()`, `json_decode()`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra tệp có tồn tại không và đọc toàn bộ nội dung.
     *   - Bước 2: Giải mã JSON sang mảng kết hợp; chỉ trả về khi kết quả thực sự là mảng.
     *
     * @return array<string, mixed>|null
     */
    private function readJson(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : null;
    }

    /**
     * Chức năng: Ghi mảng dữ liệu ra tệp JSON an toàn (atomic write + đặt quyền riêng tư 0600 trên Linux/macOS).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (đường dẫn tệp đích), `$payload` (mảng dữ liệu cần lưu).
     *   - Đầu ra: Không trả về giá trị (ném `GitHubException` mã 500 nếu tạo thư mục/ghi/đổi tên thất bại).
     * Gọi đến đâu: `mkdir()`, `json_encode()`, `random_bytes()`, `file_put_contents()`, `chmod()`, `rename()`, `unlink()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Tạo thư mục cha với quyền `0700` (chỉ chủ sở hữu truy cập) nếu chưa tồn tại.
     *   - Bước 2: Chuyển dữ liệu sang chuỗi JSON (giữ nguyên tiếng Việt và dấu `/`).
     *   - Bước 3: Ghi vào một tệp tạm có hậu tố ngẫu nhiên, đặt quyền `0600` (chỉ mình chủ sở hữu đọc/ghi).
     *   - Bước 4: Đổi tên (`rename`) tệp tạm đè lên tệp chính để đảm bảo không bao giờ có tệp bị ghi dở dang nếu mất điện/lỗi giữa chừng.
     *
     * @param array<string, mixed> $payload
     */
    private function writeJson(string $path, array $payload): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new GitHubException('Không tạo được thư mục lưu phiên GitHub.', 500);
        }

        $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // Ghi ra tệp tạm rồi đổi tên (atomic rename) để tránh hỏng tệp khi nhiều tiến trình cùng truy cập.
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $encoded) === false) {
            throw new GitHubException('Không lưu được dữ liệu đăng nhập GitHub.', 500);
        }
        // Đặt quyền 0600 trên Unix để người dùng khác trên cùng máy không thể đọc token.
        if (DIRECTORY_SEPARATOR === '/') {
            @chmod($tmp, 0600);
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new GitHubException('Không ghi đè được tệp phiên GitHub.', 500);
        }
        if (DIRECTORY_SEPARATOR === '/') {
            @chmod($path, 0600);
        }
    }

    /**
     * Chức năng: Xóa một tệp trên đĩa nếu nó đang tồn tại; nếu xóa thất bại thì báo lỗi 500 rõ ràng.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (đường dẫn tệp cần xóa), `$errorMessage` (thông báo lỗi nếu xóa thất bại).
     *   - Đầu ra: Không trả về giá trị.
     * Gọi đến đâu: `is_file()`, `unlink()`, `GitHubException`.
     * Cách hoạt động:
     *   - Nếu tệp tồn tại mà `unlink()` trả `false` thì ném `GitHubException` mã 500.
     */
    private function removeFile(string $path, string $errorMessage): void
    {
        if (is_file($path) && !@unlink($path)) {
            throw new GitHubException($errorMessage, 500);
        }
    }

    /**
     * Chức năng: Tính đường dẫn mặc định để lưu tệp phiên GitHub bên ngoài thư mục dự án (tránh lỡ tay commit token lên Git).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (đọc biến môi trường hệ điều hành).
     *   - Đầu ra: Đường dẫn tuyệt đối dạng `<config-dir>/git-gui/github-session.json`.
     * Gọi đến đâu: `getenv()` (`XDG_CONFIG_HOME`, `HOME`, `USERPROFILE`), `sys_get_temp_dir()`.
     * Cách hoạt động:
     *   - Bước 1: Ưu tiên biến `XDG_CONFIG_HOME` (chuẩn Linux).
     *   - Bước 2: Nếu không có, lấy thư mục chính `HOME` (Linux/macOS) hoặc `USERPROFILE` (Windows) rồi nối thêm `/.config`.
     *   - Bước 3: Cuối cùng mới dùng thư mục tạm hệ thống (`sys_get_temp_dir()`) làm phương án dự phòng, và nối `/git-gui/github-session.json`.
     */
    private static function defaultPath(): string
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

        return $base . DIRECTORY_SEPARATOR . 'git-gui' . DIRECTORY_SEPARATOR . 'github-session.json';
    }
}
