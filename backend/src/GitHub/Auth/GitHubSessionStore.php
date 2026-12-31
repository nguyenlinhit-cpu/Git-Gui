<?php
/**
 * Làm gì: Lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);



namespace App\GitHub\Auth;

use App\GitHub\GitHubException;


final class GitHubSessionStore
{
    private readonly string $filePath;
    private readonly string $deviceFilePath;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     */
    public function __construct(?string $filePath = null)
    {
        $this->filePath = $filePath ?? self::defaultPath();
        $this->deviceFilePath = dirname($this->filePath) . DIRECTORY_SEPARATOR . 'github-device.json';
    }

    /**
     * Làm gì: Đưa ra kết quả đường dẫn đầy đủ của tệp phiên chính (github-session.json).
     */
    public function path(): string
    {
        return $this->filePath;
    }

    /**
     * Làm gì: Đọc thông tin tài khoản được phép hiển thị trên giao diện.
     * Cách làm:
     * 1. Đọc tệp đăng nhập và kiểm tra có thông tin tài khoản hợp lệ.
     * 2. Lấy tên, email, ảnh và thời điểm đăng nhập.
     * 3. Giữ mã truy cập bí mật ở phía máy chủ.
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
     * Làm gì: Đọc mã truy cập bí mật (hoặc chuỗi đánh dấu 'gh-cli') chỉ dùng ở phía phần máy chủ để gọi API GitHub.
     * Cách làm:
     * 1. Đọc JSON (văn bản dữ liệu theo tên và giá trị) từ tệp phiên chính.
     * 2. Kiểm tra khóa mã truy cập có phải chuỗi khác rỗng không; có thì đưa ra kết quả, không thì trả không có giá trị.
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
     * Làm gì: Lưu phiên đăng nhập mới (mã truy cập, thông tin tài khoản, thời điểm đăng nhập) xuống tệp phiên chính.
     * Cách làm:
     * 1. Lấy các thông tin cần dùng cho công việc này.
     * 2. Lưu phiên đăng nhập mới (mã truy cập, thông tin tài khoản, thời điểm đăng nhập) xuống tệp phiên chính.
     * 3. Đưa kết quả cho nơi gọi hoặc báo lỗi khi không thể hoàn tất.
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
     * Làm gì: Xóa tệp phiên đăng nhập chính khi người dùng đăng xuất.
     */
    public function clear(): void
    {
        $this->removeFile($this->filePath, 'Không thể xóa tệp phiên GitHub khi đăng xuất.');
    }

    /**
     * Làm gì: Đọc GitHub OAuth Client ID đã được ghi nhớ từ lần đăng nhập trình duyệt trước đó.
     * Cách làm:
     * 1. Lấy các thông tin cần dùng cho công việc này.
     * 2. Đọc GitHub OAuth Client ID đã được ghi nhớ từ lần đăng nhập trình duyệt trước đó.
     * 3. Đưa kết quả cho nơi gọi hoặc báo lỗi khi không thể hoàn tất.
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
     * Làm gì: Đọc thông tin lần đăng nhập bằng trình duyệt đang chờ.
     * Cách làm:
     * 1. Đọc tệp trạng thái đăng nhập.
     * 2. Kiểm tra phần đang chờ có đúng dạng thông tin cần dùng hay không.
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
     * Làm gì: Lưu lần đăng nhập đang chờ mà không làm mất mã ứng dụng đã nhớ.
     * Cách làm:
     * 1. Chọn mã ứng dụng mới hoặc giữ mã đã lưu.
     * 2. Gom trạng thái đang chờ và ghi an toàn vào tệp riêng.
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
     * Làm gì: Xóa lần xác nhận đang chờ nhưng giữ cài đặt dùng cho lần sau.
     * Cách làm:
     * 1. Đọc mã ứng dụng đã được ghi nhớ.
     * 2. Nếu có mã thì chỉ giữ mã đó, nếu không thì xóa tệp trạng thái.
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
     * Làm gì: Đọc một tệp dữ liệu đã lưu trên máy.
     * Cách làm:
     * 1. Nếu không có tệp thì xem như chưa có dữ liệu.
     * 2. Đọc nội dung và chỉ nhận khi có thể tách thành dữ liệu hợp lệ.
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
     * Làm gì: Ghi thông tin đăng nhập vào tệp mà không để lại bản ghi dở.
     * Cách làm:
     * 1. Tạo thư mục lưu nếu cần và giới hạn quyền truy cập.
     * 2. Ghi vào tệp tạm với quyền riêng tư.
     * 3. Chuyển tệp đã ghi xong thành bản chính; báo lỗi nếu không hoàn tất được.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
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
     * Làm gì: Xóa một tệp trên đĩa nếu nó đang tồn tại; nếu xóa thất bại thì báo lỗi 500 rõ ràng.
     */
    private function removeFile(string $path, string $errorMessage): void
    {
        if (is_file($path) && !@unlink($path)) {
            throw new GitHubException($errorMessage, 500);
        }
    }

    /**
     * Làm gì: Chọn tệp giữ đăng nhập nằm ngoài kho mã nguồn.
     * Cách làm:
     * 1. Tìm thư mục cấu hình hệ thống hoặc thư mục cá nhân.
     * 2. Đặt tệp vào nơi riêng của Git GUI để tránh đưa nhầm thông tin bí mật vào Git.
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
