<?php

declare(strict_types=1);

namespace App\GitHub;

/**
 * Lưu và xóa phiên đăng nhập GitHub + trạng thái Device Flow ngoài thư mục repo (quyền 0600).
 */
final class GitHubSessionStore
{
    private readonly string $filePath;
    private readonly string $deviceFilePath;

    public function __construct(?string $filePath = null)
    {
        $this->filePath = $filePath ?? self::defaultPath();
        $this->deviceFilePath = dirname($this->filePath) . DIRECTORY_SEPARATOR . 'github-device.json';
    }

    public function path(): string
    {
        return $this->filePath;
    }

    /**
     * Trả về thông tin phiên an toàn (không bao gồm token).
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

    public function clear(): void
    {
        $this->removeFile($this->filePath, 'Không thể xóa tệp phiên GitHub khi đăng xuất.');
    }

    /**
     * Đọc token (hoặc dấu 'gh-cli') cho các dịch vụ backend sử dụng; không gửi ra frontend.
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
     * @param array<string, mixed> $payload
     */
    private function writeJson(string $path, array $payload): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new GitHubException('Không tạo được thư mục lưu phiên GitHub.', 500);
        }

        $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $encoded) === false) {
            throw new GitHubException('Không lưu được dữ liệu đăng nhập GitHub.', 500);
        }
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

    private function removeFile(string $path, string $errorMessage): void
    {
        if (is_file($path) && !@unlink($path)) {
            throw new GitHubException($errorMessage, 500);
        }
    }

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
