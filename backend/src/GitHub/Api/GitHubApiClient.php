<?php
/**
 * Làm gì: Gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);



namespace App\GitHub\Api;

use App\GitHub\GitHubException;


final class GitHubApiClient
{
    private const API_BASE = 'https://api.github.com';
    private const DEVICE_CODE_URL = 'https://github.com/login/device/code';
    private const DEVICE_TOKEN_URL = 'https://github.com/login/oauth/access_token';
    private const TIMEOUT_SECONDS = 10;

    /** @var callable(string, list<string>, string, ?string): array{status: int, body: string} */
    private $transport;
    private readonly bool $hasCustomTransport;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     *
     * @param (callable(string, list<string>, string, ?string): array{status: int, body: string})|null $transport
     */
    public function __construct(?callable $transport = null)
    {
        $this->hasCustomTransport = $transport !== null;
        $this->transport = $transport ?? $this->defaultTransport(...);
    }

    /**
     * Làm gì: Xin mã để người dùng xác nhận đăng nhập GitHub bằng trình duyệt.
     * Cách làm:
     * 1. Gửi tên ứng dụng và quyền cần dùng đến GitHub.
     * 2. Kiểm tra phản hồi có mã xác nhận cùng nơi mở trình duyệt.
     * 3. Gom thời hạn và nhịp kiểm tra để giao diện hướng dẫn người.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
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
     * Làm gì: Hỏi GitHub xem người dùng đã xác nhận mã đăng nhập chưa.
     * Cách làm:
     * 1. Gửi mã đang chờ đến GitHub.
     * 2. Phân biệt đã được chấp nhận, vẫn đang chờ, cần chờ lâu hơn hoặc đã bị từ chối.
     * 3. Chỉ lấy mã truy cập khi việc xác nhận đã hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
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
     * Làm gì: Kiểm tra mã truy cập và đọc tài khoản GitHub tương ứng.
     * Cách làm:
     * 1. Gửi yêu cầu đọc tài khoản bằng mã truy cập được cung cấp.
     * 2. Kiểm tra kết quả và lấy các thông tin hồ sơ cần hiển thị.
     * 3. Nếu email công khai không có thì thử tìm email chính đã xác nhận.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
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
        // Nếu người dùng ẩn email công khai trên trang cá nhân, thử gọi thêm /user/emails (nếu token có quyền user:email).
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
     * Làm gì: Đọc các kho mà tài khoản có thể truy cập trên GitHub.
     * Cách làm:
     * 1. Giới hạn số kho cần đọc trong phạm vi cho phép.
     * 2. Nhờ GitHub liệt kê kho của tài khoản, kho cộng tác và kho của tổ chức.
     * 3. Kiểm tra kết quả trước khi chuyển cho phần hiển thị.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchUserRepos(string $token, int $perPage = 100): array
    {
        $limit = max(1, min(100, $perPage));
        $headers = [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: Git-GUI-PHP',
        ];
        $url = self::API_BASE . "/user/repos?affiliation=owner,collaborator,organization_member&sort=updated&direction=desc&per_page={$limit}";
        $response = ($this->transport)($url, $headers, 'GET', null);
        $status = $response['status'];

        if ($status === 401) {
            throw new GitHubException('Phiên GitHub không hợp lệ hoặc đã hết hạn. Hãy đăng nhập lại.', 401);
        }
        if ($status === 403) {
            $data = $this->decodeJson($response['body']);
            $detail = is_string($data['message'] ?? null) ? $data['message'] : 'Token không đủ quyền đọc danh sách repository.';
            throw new GitHubException('GitHub từ chối đọc repository: ' . $detail, 403);
        }
        if ($status < 200 || $status >= 300) {
            $data = $this->decodeJson($response['body']);
            $detail = is_string($data['message'] ?? null) ? $data['message'] : "HTTP {$status}";
            throw new GitHubException('Không tải được danh sách repository từ GitHub: ' . $detail, 502);
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new GitHubException('Danh sách repository từ GitHub không hợp lệ.', 502);
        }

        return array_values(array_filter($decoded, 'is_array'));
    }

    /**
     * Làm gì: Đọc dữ liệu ở một địa chỉ do GitHub cung cấp.
     * Cách làm:
     * 1. Ghép địa chỉ cùng thông tin đăng nhập cần thiết.
     * 2. Gửi yêu cầu và đọc phản hồi.
     * 3. Phân biệt thiếu quyền, không tìm thấy và lỗi kết nối trước khi dùng dữ liệu.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @return array<mixed>
     */
    public function getJson(string $token, string $endpoint, string $version = '2022-11-28'): array
    {
        $cleanEndpoint = ltrim($endpoint, '/');
        $headers = [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: Git-GUI-PHP',
        ];
        $headers[2] = 'X-GitHub-Api-Version: ' . $version;
        $response = ($this->transport)(self::API_BASE . '/' . $cleanEndpoint, $headers, 'GET', null);
        $status = $response['status'];
        $decoded = json_decode($response['body'], true);

        if ($status === 401) {
            throw new GitHubException('Phiên GitHub không hợp lệ hoặc đã hết hạn. Hãy đăng nhập lại.', 401);
        }
        if ($status === 403) {
            $detail = is_array($decoded) && is_string($decoded['message'] ?? null) ? $decoded['message'] : 'Không có quyền truy cập tài nguyên này.';
            throw new GitHubException('GitHub từ chối truy cập: ' . $detail, 403);
        }
        if ($status === 410) throw new GitHubException('Tính năng này chưa được bật hoặc không còn khả dụng trong repository.', 410);
        if ($status === 404) {
            throw new GitHubException('Không tìm thấy repository hoặc tệp trên GitHub.', 404);
        }
        if ($status < 200 || $status >= 300) {
            $detail = is_array($decoded) && is_string($decoded['message'] ?? null) ? $decoded['message'] : "HTTP {$status}";
            throw new GitHubException('Lỗi khi đọc dữ liệu từ GitHub: ' . $detail, 502);
        }
        if (!is_array($decoded)) {
            throw new GitHubException('Phản hồi JSON từ GitHub không hợp lệ.', 502);
        }

        return $decoded;
    }

    /**
     * Làm gì: Nhờ GitHub tạo kho mới cho tài khoản đang.
     * Cách làm:
     * 1. Gửi tên kho cùng các lựa chọn được cung cấp.
     * 2. Kiểm tra GitHub đã tạo xong và phản hồi có đủ tên cùng chủ kho.
     * 3. Giữ dữ liệu kho để phần tạo hoặc xuất bản kho dùng tiếp.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function createRepository(string $token, array $payload): array
    {
        $response = ($this->transport)(self::API_BASE . '/user/repos', [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2026-03-10',
            'User-Agent: Git-GUI-PHP',
            'Content-Type: application/json',
        ], 'POST', json_encode($payload, JSON_THROW_ON_ERROR));
        $data = $this->decodeJson($response['body']);
        if ($response['status'] !== 201) {
            $detail = is_string($data['message'] ?? null) ? $data['message'] : 'HTTP ' . $response['status'];
            // Ghép thêm các thông điệp chi tiết trong mảng `errors` (ví dụ: tên repo đã tồn tại).
            foreach (is_array($data['errors'] ?? null) ? $data['errors'] : [] as $error) {
                if (is_array($error) && is_string($error['message'] ?? null)) {
                    $detail .= ' ' . $error['message'];
                }
            }
            throw new GitHubException('Không tạo được repository: ' . $detail,
                in_array($response['status'], [400, 401, 403, 404, 422], true) ? $response['status'] : 502);
        }
        if (!is_string($data['name'] ?? null) || !is_string($data['owner']['login'] ?? null)) {
            throw new GitHubException('GitHub đã nhận yêu cầu nhưng phản hồi thiếu thông tin repo. Hãy tải lại danh sách trước khi thử lại.', 502);
        }
        return $data;
    }

    /**
     * Làm gì: Gửi thao tác tạo, sửa hoặc xóa dữ liệu trong một kho GitHub.
     * Cách làm:
     * 1. Chỉ chấp nhận loại thao tác và phạm vi địa chỉ được phép.
     * 2. Gửi nội dung cùng thông tin đăng nhập.
     * 3. Kiểm tra kết quả, ghi nhận trạng thái và báo rõ khi GitHub từ chối.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function mutateJson(string $token, string $endpoint, string $method, ?array $payload = null, array $successStatuses = [200, 201, 204]): array
    {
        // Giới hạn an toàn: chỉ cho phép các phương thức ghi và chỉ trong phạm vi endpoint `repos/...`.
        if (!in_array($method, ['POST', 'PATCH', 'PUT', 'DELETE'], true) || !str_starts_with($endpoint, 'repos/')) {
            throw new GitHubException('Thao tác GitHub không hợp lệ.', 400);
        }
        $response = ($this->transport)(self::API_BASE . '/' . $endpoint, [
            'Accept: application/vnd.github+json', 'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2026-03-10', 'User-Agent: Git-GUI-PHP', 'Content-Type: application/json',
        ], $method, $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR));
        $status = $response['status'];
        if ($status === 204 && in_array(204, $successStatuses, true)) return ['status' => 204, 'data' => []];
        $data = json_decode($response['body'], true);
        if (!in_array($status, $successStatuses, true)) {
            error_log('Git GUI: GitHub operation failed (HTTP ' . $status . ').');
            $detail = is_array($data) && is_string($data['message'] ?? null) ? $data['message'] : 'HTTP ' . $status;
            if (is_array($data['errors'] ?? null)) foreach ($data['errors'] as $error) {
                if (is_array($error) && is_string($error['message'] ?? null)) $detail .= ' ' . $error['message'];
            }
            // Giải thích rõ ràng hơn khi gộp nhánh bị xung đột (HTTP 409 trên endpoint /merges).
            if ($status === 409 && str_ends_with($endpoint, '/merges')) $detail = 'Không thể gộp nhánh do xung đột hoặc lịch sử không tương thích. ' . $detail;
            throw new GitHubException('Thao tác GitHub thất bại: ' . $detail,
                in_array($status, [400, 401, 403, 404, 409, 422, 429], true) ? $status : 502);
        }
        if (!is_array($data)) throw new GitHubException('GitHub trả về dữ liệu không hợp lệ. Hãy tải lại danh sách trước khi thử lại.', 502);
        return ['status' => $status, 'data' => $data];
    }

    /**
     * Làm gì: Nhờ GitHub dựng bản xem trước của bài viết.
     * Cách làm:
     * 1. Gửi nội dung bài viết cùng tên kho liên quan.
     * 2. Chỉ nhận phần hiển thị khi GitHub xử lý thành công; nếu lỗi thì báo lại.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function renderMarkdown(string $token, string $text, string $context): string
    {
        $response = ($this->transport)(self::API_BASE . '/markdown', [
            'Accept: text/html', 'Authorization: Bearer ' . $token, 'Content-Type: application/json',
            'X-GitHub-Api-Version: 2026-03-10', 'User-Agent: Git-GUI-PHP',
        ], 'POST', json_encode(['text' => $text, 'mode' => 'gfm', 'context' => $context], JSON_THROW_ON_ERROR));
        if ($response['status'] !== 200) {
            throw new GitHubException('Không tải được bản xem trước Markdown (HTTP ' . $response['status'] . ').',
                in_array($response['status'], [401, 403, 422, 429], true) ? $response['status'] : 502);
        }
        return $response['body'];
    }

    /**
     * Làm gì: Tải nguyên nội dung một tệp từ GitHub.
     * Cách làm:
     * 1. Ghép địa chỉ tệp cùng quyền truy cập.
     * 2. Cho phép chuyển sang địa chỉ tải xuống mà GitHub chỉ dẫn.
     * 3. Kiểm tra thành công rồi giữ nguyên nội dung tệp, không đọc như văn bản dữ liệu.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function downloadBinary(string $token, string $endpoint): string
    {
        $cleanEndpoint = ltrim($endpoint, '/');
        $url = self::API_BASE . '/' . $cleanEndpoint;
        $headers = [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: Git-GUI-PHP',
        ];

        // Khi chạy thật, cho phép theo chuyển hướng 302 (sang codeload.github.com) và kéo dài timeout tới 120s.
        $response = $this->hasCustomTransport
            ? ($this->transport)($url, $headers, 'GET', null)
            : $this->defaultTransport($url, $headers, 'GET', null, true, 120);
        $status = $response['status'];

        if ($status === 401) {
            throw new GitHubException('Phiên GitHub không hợp lệ hoặc đã hết hạn. Hãy đăng nhập lại.', 401);
        }
        if ($status === 403) {
            throw new GitHubException('GitHub từ chối tải tệp ZIP (thiếu quyền hoặc vượt giới hạn).', 403);
        }
        if ($status === 404) {
            throw new GitHubException('Không tìm thấy nhánh hoặc tệp ZIP trên GitHub.', 404);
        }
        if ($status < 200 || $status >= 300) {
            throw new GitHubException("Không tải được tệp ZIP từ GitHub (HTTP {$status}).", 502);
        }
        if ($response['body'] === '') {
            throw new GitHubException('Tệp ZIP trả về từ GitHub bị rỗng.', 502);
        }

        return $response['body'];
    }

    /**
     * Làm gì: Thử đọc email chính đã được xác nhận của tài khoản.
     * Cách làm:
     * 1. Đọc danh sách email mà quyền truy cập hiện tại cho phép xem.
     * 2. Chọn email vừa là email chính vừa đã xác nhận.
     * 3. Nếu không có quyền hoặc không đọc được thì để trống phần thông tin phụ này.
     *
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
            // Ưu tiên cao nhất: email chính (primary) đã xác minh (verified).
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
     * Làm gì: Gửi yêu cầu mạng đến GitHub qua kết nối được mã hóa.
     * Cách làm:
     * 1. Ưu tiên công cụ gửi yêu cầu mạng có kiểm tra chứng chỉ khi máy có hỗ trợ.
     * 2. Nếu không có công cụ đó thì dùng cách đọc mạng sẵn có của PHP.
     * 3. Áp dụng thời gian chờ và báo lỗi khi không kết nối hoặc không đọc được phản hồi.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    private function defaultTransport(
        string $url,
        array $headers,
        string $method = 'GET',
        ?string $body = null,
        bool $followRedirects = false,
        int $timeout = self::TIMEOUT_SECONDS,
    ): array {
        // Nhánh 1: Ưu tiên dùng cURL vì ổn định, kiểm soát timeout và SSL tốt hơn.
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new GitHubException('Không khởi tạo được kết nối tới GitHub.', 502);
            }
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
                CURLOPT_FOLLOWLOCATION => $followRedirects,
                CURLOPT_MAXREDIRS => $followRedirects ? 5 : 0,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CUSTOMREQUEST => $method,
            ];
            if ($method === 'POST') {
                $opts[CURLOPT_POST] = true;
            }
            if (in_array($method, ['POST', 'PATCH', 'PUT'], true)) {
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

        // Nhánh 2: Dự phòng bằng PHP HTTP stream khi môi trường chưa bật extension curl.
        $httpOpts = [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => $followRedirects ? 1 : 0,
            'max_redirects' => $followRedirects ? 5 : 1,
        ];
        if (in_array($method, ['POST', 'PATCH', 'PUT'], true)) {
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
        // Tách mã trạng thái HTTP 3 chữ số từ dòng đầu tiên kiểu "HTTP/1.1 200 OK".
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
     * Làm gì: Đọc văn bản dữ liệu từ phản hồi GitHub.
     *
     * @return array<string, mixed>
     */
    private function decodeJson(string $body): array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
