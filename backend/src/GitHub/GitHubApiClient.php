<?php

declare(strict_types=1);

namespace App\GitHub;

/**
 * Gọi GitHub REST & OAuth Device Flow API để đăng nhập trình duyệt hoặc xác thực PAT.
 */
final class GitHubApiClient
{
    private const API_BASE = 'https://api.github.com';
    private const DEVICE_CODE_URL = 'https://github.com/login/device/code';
    private const DEVICE_TOKEN_URL = 'https://github.com/login/oauth/access_token';
    private const TIMEOUT_SECONDS = 10;

    /** @var callable(string, list<string>, string, ?string): array{status: int, body: string} */
    private $transport;

    /**
     * @param (callable(string, list<string>, string, ?string): array{status: int, body: string})|null $transport
     */
    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport ?? $this->defaultTransport(...);
    }

    /**
     * Khởi tạo GitHub OAuth Device Flow (tương tự `gh auth login` bằng trình duyệt).
     *
     * @return array{deviceCode: string, userCode: string, verificationUri: string, expiresIn: int, interval: int}
     */
    public function requestDeviceCode(string $clientId, string $scope = 'read:user user:email'): array
    {
        $headers = [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: Git-GUI-PHP',
        ];
        $body = http_build_query(['client_id' => $clientId, 'scope' => $scope], '', '&', PHP_QUERY_RFC3986);
        $response = ($this->transport)(self::DEVICE_CODE_URL, $headers, 'POST', $body);
        $data = $this->decodeJson($response['body']);

        if ($response['status'] < 200 || $response['status'] >= 300 || isset($data['error'])) {
            $err = is_string($data['error_description'] ?? null)
                ? $data['error_description']
                : (is_string($data['error'] ?? null) ? $data['error'] : "HTTP {$response['status']}");
            if (($data['error'] ?? null) === 'unauthorized_client' || ($data['error'] ?? null) === 'unsupported_grant_type') {
                throw new GitHubException('OAuth App chưa bật Device Flow hoặc Client ID không hợp lệ: ' . $err, 400);
            }
            throw new GitHubException('Không khởi tạo được đăng nhập trình duyệt GitHub: ' . $err, 502);
        }

        $deviceCode = is_string($data['device_code'] ?? null) ? trim($data['device_code']) : '';
        $userCode = is_string($data['user_code'] ?? null) ? trim($data['user_code']) : '';
        $verificationUri = is_string($data['verification_uri'] ?? null) ? trim($data['verification_uri']) : 'https://github.com/login/device';
        if ($deviceCode === '' || $userCode === '') {
            throw new GitHubException('Phản hồi Device Flow từ GitHub không đầy đủ.', 502);
        }

        return [
            'deviceCode' => $deviceCode,
            'userCode' => $userCode,
            'verificationUri' => $verificationUri,
            'expiresIn' => max(60, (int) ($data['expires_in'] ?? 900)),
            'interval' => max(5, (int) ($data['interval'] ?? 5)),
        ];
    }

    /**
     * Hỏi GitHub xem người dùng đã xác nhận mã trên trình duyệt hay chưa.
     *
     * @return array{status: 'authorized', token: string}|array{status: 'pending'}|array{status: 'slow_down', interval: ?int}
     */
    public function pollDeviceToken(string $clientId, string $deviceCode): array
    {
        $headers = [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: Git-GUI-PHP',
        ];
        $body = http_build_query([
            'client_id' => $clientId,
            'device_code' => $deviceCode,
            'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
        ], '', '&', PHP_QUERY_RFC3986);

        $response = ($this->transport)(self::DEVICE_TOKEN_URL, $headers, 'POST', $body);
        $data = $this->decodeJson($response['body']);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            $detail = is_string($data['error_description'] ?? null) ? $data['error_description'] : "HTTP {$response['status']}";
            throw new GitHubException('Lỗi kiểm tra trạng thái xác nhận GitHub: ' . $detail, 502);
        }

        $token = is_string($data['access_token'] ?? null) ? trim($data['access_token']) : '';
        if ($token !== '') {
            return ['status' => 'authorized', 'token' => $token];
        }

        $error = is_string($data['error'] ?? null) ? $data['error'] : '';
        if ($error === 'authorization_pending') {
            return ['status' => 'pending'];
        }
        if ($error === 'slow_down') {
            $interval = isset($data['interval']) && is_numeric($data['interval']) ? max(5, (int) $data['interval']) : null;

            return ['status' => 'slow_down', 'interval' => $interval];
        }
        if ($error === 'expired_token') {
            throw new GitHubException('Mã xác nhận đã hết hạn. Hãy bấm đăng nhập lại.', 410);
        }
        if ($error === 'access_denied') {
            throw new GitHubException('Bạn đã từ chối cấp quyền đăng nhập trên GitHub.', 403);
        }

        $desc = is_string($data['error_description'] ?? null) ? $data['error_description'] : ($error !== '' ? $error : 'không rõ nguyên nhân');
        throw new GitHubException('Đăng nhập trình duyệt GitHub thất bại: ' . $desc, 400);
    }

    /**
     * Gọi GitHub REST API dạng JSON với token đã đăng nhập.
     *
     * @param array<string, mixed>|null $payload
     * @return array<mixed>
     */
    public function requestJson(string $method, string $path, string $token, ?array $payload = null): array
    {
        $headers = [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: Git-GUI-PHP',
        ];
        $body = null;
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $url = str_starts_with($path, 'https://') ? $path : self::API_BASE . $path;
        $response = ($this->transport)($url, $headers, $method, $body);
        $status = $response['status'];
        $data = $this->decodeJson($response['body']);

        if ($status === 401) {
            throw new GitHubException('Token GitHub không hợp lệ hoặc đã hết hạn.', 401);
        }
        if ($status === 403) {
            $detail = is_string($data['message'] ?? null) ? $data['message'] : 'Token không đủ quyền hoặc bị giới hạn tốc độ.';
            throw new GitHubException('GitHub từ chối truy cập: ' . $detail, 403);
        }
        if ($status === 422) {
            $detail = is_string($data['message'] ?? null) ? $data['message'] : 'Dữ liệu gửi lên GitHub không hợp lệ.';
            throw new GitHubException('GitHub báo dữ liệu không hợp lệ: ' . $detail, 422);
        }
        if ($status < 200 || $status >= 300) {
            $detail = is_string($data['message'] ?? null) ? $data['message'] : "HTTP {$status}";
            throw new GitHubException('Lỗi gọi GitHub API: ' . $detail, 502);
        }

        return $data;
    }

    /**
     * Xác thực token qua GET /user (và thử lấy email chính nếu email công khai trống).
     *
     * @return array{login: string, name: string, email: ?string, avatarUrl: string, profileUrl: string}
     */
    public function fetchAuthenticatedUser(string $token): array
    {
        $headers = [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: Git-GUI-PHP',
        ];

        $response = ($this->transport)(self::API_BASE . '/user', $headers, 'GET', null);
        $status = $response['status'];
        $data = $this->decodeJson($response['body']);

        if ($status === 401) {
            throw new GitHubException('Token GitHub không hợp lệ hoặc đã hết hạn.', 401);
        }
        if ($status === 403) {
            $detail = is_string($data['message'] ?? null) ? $data['message'] : 'Token không đủ quyền hoặc bị giới hạn tốc độ.';
            throw new GitHubException('GitHub từ chối truy cập: ' . $detail, 403);
        }
        if ($status < 200 || $status >= 300) {
            $detail = is_string($data['message'] ?? null) ? $data['message'] : "HTTP {$status}";
            throw new GitHubException('Không xác thực được với GitHub: ' . $detail, 502);
        }

        $login = is_string($data['login'] ?? null) ? trim($data['login']) : '';
        if ($login === '') {
            throw new GitHubException('Phản hồi từ GitHub thiếu tên tài khoản.', 502);
        }

        $name = is_string($data['name'] ?? null) && trim($data['name']) !== '' ? trim($data['name']) : $login;
        $email = is_string($data['email'] ?? null) && trim($data['email']) !== '' ? trim($data['email']) : null;
        if ($email === null) {
            $email = $this->tryFetchPrimaryEmail($headers);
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
     * @param list<string> $headers
     */
    private function tryFetchPrimaryEmail(array $headers): ?string
    {
        try {
            $response = ($this->transport)(self::API_BASE . '/user/emails', $headers, 'GET', null);
        } catch (GitHubException) {
            return null;
        }
        if ($response['status'] < 200 || $response['status'] >= 300) {
            return null;
        }
        $decoded = json_decode($response['body'], true);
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
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    private function defaultTransport(string $url, array $headers, string $method = 'GET', ?string $body = null): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new GitHubException('Không khởi tạo được kết nối tới GitHub.', 502);
            }
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CUSTOMREQUEST => $method,
            ];
            if ($method === 'POST') {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = $body ?? '';
            }
            curl_setopt_array($ch, $opts);
            $respBody = curl_exec($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!is_string($respBody) || $status === 0) {
                throw new GitHubException('Không thể kết nối tới GitHub: ' . ($error !== '' ? $error : 'lỗi mạng.'), 502);
            }

            return ['status' => $status, 'body' => $respBody];
        }

        $httpOpts = [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => self::TIMEOUT_SECONDS,
            'ignore_errors' => true,
            'follow_location' => 0,
        ];
        if ($method === 'POST') {
            $httpOpts['content'] = $body ?? '';
        }
        $context = stream_context_create([
            'http' => $httpOpts,
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $respBody = @file_get_contents($url, false, $context);
        if (!is_string($respBody)) {
            $last = error_get_last();
            $reason = is_array($last) && is_string($last['message'] ?? null) ? $last['message'] : 'kiểm tra kết nối mạng hoặc bật openssl/curl trong PHP.';
            throw new GitHubException('Không thể kết nối tới GitHub: ' . $reason, 502);
        }

        $status = 0;
        $responseHeaders = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? []);
        if (is_array($responseHeaders) && isset($responseHeaders[0]) && preg_match('/\s(\d{3})\b/', (string) $responseHeaders[0], $match)) {
            $status = (int) $match[1];
        }
        if ($status === 0) {
            throw new GitHubException('Phản hồi HTTP không hợp lệ từ GitHub.', 502);
        }

        return ['status' => $status, 'body' => $respBody];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $body): array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
