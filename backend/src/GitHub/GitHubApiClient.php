<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: GitHubApiClient.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Đóng vai trò "người đưa thư HTTP" giao tiếp trực tiếp với máy chủ GitHub
 *      (`https://api.github.com` và các đường dẫn OAuth của `https://github.com`).
 *    - Cung cấp đầy đủ các thao tác mạng cần thiết cho toàn bộ ứng dụng:
 *      + Luồng đăng nhập OAuth Device Flow (`requestDeviceCode`, `pollDeviceToken`).
 *      + Đọc thông tin tài khoản & email chính (`fetchAuthenticatedUser`).
 *      + Đọc danh sách repo, đọc JSON tổng quát (`fetchUserRepos`, `getJson`).
 *      + Tạo repo, gửi thay đổi dữ liệu (`createRepository`, `mutateJson`),
 *        dựng bản xem trước Markdown (`renderMarkdown`), và tải tệp nhị phân ZIP (`downloadBinary`).
 *    - Tự động xử lý lỗi HTTP (401, 403, 404, 409, 410, 422, 429, 502) sang thông báo tiếng Việt dễ hiểu.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được sử dụng bởi: `AuthenticateGitHub`, `CreateGitHubRepository`,
 *      `GetGitHubRepositoryOptions`, `ListGitHubRepositories`, `ReadGitHubRepository`,
 *      `Repository\RepositoryAccess`, `Repositories\ListGitHubRepositories`,
 *      `Repositories\PublishGitHubRepository`, cùng các nhánh Discovery / Forks / Branches.
 *    - Gọi tới:
 *      + Các endpoint HTTPS của GitHub (`https://github.com/login/device/code`,
 *        `https://github.com/login/oauth/access_token`, `https://api.github.com/...`).
 *      + Tầng vận chuyển mạng PHP: ưu tiên `cURL` (`curl_init`/`curl_exec`), dự phòng
 *        `file_get_contents` + `stream_context_create`, hoặc hàm `$transport` giả lập khi chạy test.
 *      + `GitHubException`: ném lỗi có mã HTTP chuẩn khi kết nối hoặc API gặp sự cố.
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Mọi hàm công khai đều gắn đầy đủ header chuẩn GitHub (`Accept`, `Authorization: Bearer ...`,
 *      `X-GitHub-Api-Version`, `User-Agent`), gọi qua `$this->transport`, kiểm tra mã HTTP
 *      và cấu trúc dữ liệu trả về, rồi trả kết quả sạch hoặc ném `GitHubException`.
 * ============================================================================
 */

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
    private readonly bool $hasCustomTransport;

    /**
     * Chức năng: Khởi tạo client giao tiếp GitHub API với hàm vận chuyển HTTP tùy chọn (để dễ chèn mock khi kiểm thử).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$transport` (hàm nhận `(url, headers, method, body)` và trả `['status', 'body']`, hoặc `null` để dùng kết nối thật).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `GitHubApiClient`).
     * Gọi đến đâu: Tham chiếu phương thức `$this->defaultTransport(...)` khi không truyền `$transport`.
     * Cách hoạt động:
     *   - Đánh dấu `$this->hasCustomTransport` (để `downloadBinary` biết có đang chạy test hay không) và lưu hàm vận chuyển vào `$this->transport`.
     *
     * @param (callable(string, list<string>, string, ?string): array{status: int, body: string})|null $transport
     */
    public function __construct(?callable $transport = null)
    {
        $this->hasCustomTransport = $transport !== null;
        $this->transport = $transport ?? $this->defaultTransport(...);
    }

    /**
     * Chức năng: Khởi tạo GitHub OAuth Device Flow (xin mã 1 lần XXXX-XXXX và đường dẫn để người dùng mở trình duyệt xác nhận).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$clientId` (OAuth App Client ID), `$scope` (các quyền xin cấp, mặc định `'read:user user:email'`).
     *   - Đầu ra: Mảng gồm `deviceCode` (mã bí mật để hỏi token), `userCode` (mã hiển thị cho người dùng), `verificationUri`, `expiresIn`, `interval`.
     * Gọi đến đâu: `($this->transport)` tới `POST https://github.com/login/device/code`, `$this->decodeJson()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Mã hóa `client_id` và `scope` theo chuẩn form URL-encoded rồi gửi `POST` tới `DEVICE_CODE_URL`.
     *   - Bước 2: Giải mã JSON; nếu HTTP lỗi hoặc có khóa `error` thì phân biệt lỗi chưa bật Device Flow / sai Client ID (400) với lỗi cổng mạng (502).
     *   - Bước 3: Kiểm tra đủ `device_code` và `user_code`, đảm bảo `expiresIn >= 60` giây và `interval >= 5` giây rồi trả về.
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
     * Chức năng: Hỏi GitHub xem người dùng đã bấm xác nhận mã trên trình duyệt hay chưa để đổi lấy `access_token`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$clientId` (OAuth Client ID), `$deviceCode` (mã thiết bị nhận được ở bước `requestDeviceCode`).
     *   - Đầu ra: Một trong 3 trạng thái: `['status' => 'authorized', 'token' => string]`, `['status' => 'pending']`, hoặc `['status' => 'slow_down', 'interval' => ?int]`.
     * Gọi đến đâu: `($this->transport)` tới `POST https://github.com/login/oauth/access_token`, `$this->decodeJson()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Gửi `POST` kèm `client_id`, `device_code` và `grant_type` chuẩn Device Flow lên `DEVICE_TOKEN_URL`.
     *   - Bước 2: Nếu HTTP ngoài 2xx thì báo lỗi 502; nếu đã có `access_token` thì trả ngay trạng thái `authorized`.
     *   - Bước 3: Phân loại mã lỗi OAuth từ GitHub: `authorization_pending` (vẫn đang chờ), `slow_down` (hỏi quá nhanh, cần tăng chu kỳ), `expired_token` (410), `access_denied` (403), hoặc lỗi khác (400).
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
     * Chức năng: Xác thực token và lấy hồ sơ tài khoản GitHub hiện tại qua `GET /user` (và tự thử lấy email chính nếu email công khai bị ẩn).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token` (OAuth token hoặc Personal Access Token).
     *   - Đầu ra: Mảng hồ sơ gồm `login`, `name`, `email` (có thể `null`), `avatarUrl`, `profileUrl`.
     * Gọi đến đâu: `($this->transport)` tới `GET /user`, `$this->decodeJson()`, `$this->tryFetchPrimaryEmail()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Gửi `GET https://api.github.com/user` với header `Authorization: Bearer <token>`.
     *   - Bước 2: Kiểm tra mã phản hồi: 401 (token sai/hết hạn), 403 (thiếu quyền/rate limit), hoặc ngoài 2xx (502).
     *   - Bước 3: Kiểm tra phải có `login`; nếu `name` trống thì dùng `login`; nếu `email` công khai trống thì gọi `tryFetchPrimaryEmail()` để tìm email chính từ `/user/emails`.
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
     * Chức năng: Lấy danh sách repository của tài khoản và repository được cấp quyền cộng tác/tổ chức, sắp xếp theo thời gian cập nhật mới nhất.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token` (token xác thực), `$perPage` (số repo tối đa, tự kẹp trong khoảng 1–100).
     *   - Đầu ra: Danh sách các mảng dữ liệu repo thô từ GitHub API.
     * Gọi đến đâu: `($this->transport)` tới `GET /user/repos`, `$this->decodeJson()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kẹp `$perPage` về `[1, 100]` và gửi yêu cầu `GET /user/repos?affiliation=owner,collaborator,organization_member&sort=updated&direction=desc`.
     *   - Bước 2: Chuyển các lỗi 401/403/khác sang `GitHubException`.
     *   - Bước 3: Giải mã JSON, xác nhận là danh sách (`array_is_list`) và lọc giữ các phần tử là mảng.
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
     * Chức năng: Gọi một endpoint GET bất kỳ trên GitHub REST API và trả về mảng JSON đã giải mã.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token` (token xác thực), `$endpoint` (đường dẫn sau `https://api.github.com/`, ví dụ `'repos/a/b'`), `$version` (header phiên bản GitHub API).
     *   - Đầu ra: Mảng dữ liệu JSON trả về từ GitHub.
     * Gọi đến đâu: `($this->transport)` tới `GET https://api.github.com/<endpoint>`, `json_decode()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Cắt dấu `/` thừa ở đầu `$endpoint`, gắn header xác thực và phiên bản API `$version`, rồi gọi GET.
     *   - Bước 2: Phân loại rõ các mã lỗi 401, 403, 410 (tính năng bị tắt như Issues), 404 và lỗi khác sang thông báo tiếng Việt.
     *   - Bước 3: Kiểm tra JSON giải mã thành mảng hợp lệ trước khi trả về.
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
     * Chức năng: Gửi yêu cầu `POST /user/repos` tạo một repository mới trên tài khoản GitHub hiện tại.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token` (token xác thực), `$payload` (mảng cấu hình repo: tên, mô tả, private, auto_init, template...).
     *   - Đầu ra: Mảng `['name' => string, 'owner' => string]` của repository mới tạo.
     * Gọi đến đâu: `($this->transport)` tới `POST /user/repos`, `$this->decodeJson()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Mã hóa `$payload` thành JSON và gửi `POST /user/repos` với phiên bản API `2026-03-10`.
     *   - Bước 2: Nếu mã trả về khác `201 Created`, gom chi tiết lỗi từ `message` và mảng `errors` rồi ném `GitHubException` (giữ nguyên mã 4xx quen thuộc hoặc trả 502).
     *   - Bước 3: Kiểm tra phản hồi có đủ `name` và `owner.login` trước khi trả về.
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
        return ['name' => $data['name'], 'owner' => $data['owner']['login']];
    }

    /**
     * Chức năng: Gửi yêu cầu thay đổi dữ liệu (`POST`, `PATCH`, `PUT`, `DELETE`) tới các endpoint thuộc phạm vi `repos/...` trên GitHub.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$endpoint` (bắt buộc bắt đầu bằng `'repos/'`), `$method` (`POST`/`PATCH`/`PUT`/`DELETE`), `$payload` (mảng JSON hoặc `null`), `$successStatuses` (danh sách mã HTTP coi là thành công, mặc định `[200, 201, 204]`).
     *   - Đầu ra: Mảng `['status' => int, 'data' => array<mixed>]`.
     * Gọi đến đâu: `($this->transport)` tới `https://api.github.com/<endpoint>`, `error_log()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Chặn sớm nếu `$method` không thuộc 4 phương thức thay đổi hoặc `$endpoint` không bắt đầu bằng `repos/` (bảo vệ phạm vi thao tác).
     *   - Bước 2: Gửi yêu cầu HTTP; nếu trả về `204 No Content` (ví dụ xóa thành công) và 204 được chấp nhận thì trả ngay mảng rỗng.
     *   - Bước 3: Nếu mã trạng thái không nằm trong `$successStatuses`, ghi log lỗi, ghép thông điệp chi tiết (có lời giải thích riêng cho lỗi xung đột 409 khi `/merges`) và ném `GitHubException`.
     *   - Bước 4: Đảm bảo thân phản hồi là JSON mảng hợp lệ rồi trả về `['status', 'data']`.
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
     * Chức năng: Chuyển đổi văn bản Markdown (chuẩn GitHub Flavored Markdown) thành HTML xem trước bằng API `/markdown` của GitHub.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$text` (chuỗi Markdown thô), `$context` (ngữ cảnh `owner/repo` để GitHub tự gắn link `#issue`, `@user`).
     *   - Đầu ra: Chuỗi HTML đã được GitHub kết xuất sẵn.
     * Gọi đến đâu: `($this->transport)` tới `POST /markdown`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Gửi `POST /markdown` với chế độ `mode: 'gfm'` và `Accept: text/html`.
     *   - Bước 2: Nếu khác HTTP 200 thì ném `GitHubException`; thành công thì trả thẳng phần HTML trong `body`.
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
     * Chức năng: Tải tệp nhị phân (ví dụ tệp nén ZIP mã nguồn nhánh) từ GitHub REST API, tự động đi theo chuyển hướng `302 -> codeload.github.com`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$endpoint` (ví dụ `repos/owner/repo/zipball/main`).
     *   - Đầu ra: Chuỗi byte nhị phân của tệp ZIP.
     * Gọi đến đâu: `($this->transport)` (nếu đang dùng mock transport) hoặc `$this->defaultTransport(..., true, 120)`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Dựng URL và header xác thực; khi chạy thật sẽ bật `followRedirects = true` và tăng timeout lên 120 giây để kịp tải kho lớn.
     *   - Bước 2: Kiểm tra mã lỗi 401/403/404/khác và kiểm tra tệp tải về không bị rỗng rồi trả về dữ liệu nhị phân.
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
     * Chức năng: Thử lấy địa chỉ email chính đã xác minh từ endpoint `GET /user/emails` (chế độ best-effort, lỗi thì bỏ qua nhẹ nhàng).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$headers` (bộ header xác thực đã tạo sẵn ở `fetchAuthenticatedUser`).
     *   - Đầu ra: Địa chỉ email chính đã xác minh, hoặc email đã xác minh đầu tiên tìm thấy, hoặc `null` nếu không đọc được.
     * Gọi đến đâu: `($this->transport)` tới `GET /user/emails`.
     * Cách hoạt động:
     *   - Bước 1: Gọi `GET /user/emails`; nếu lỗi mạng hoặc token thiếu quyền `user:email` (HTTP khác 2xx) thì trả `null` chứ không làm hỏng quá trình đăng nhập.
     *   - Bước 2: Duyệt danh sách email: ưu tiên trả ngay mục có cả `primary` và `verified`; nếu không có thì giữ mục `verified` đầu tiên làm dự phòng.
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
     * Chức năng: Tầng gửi yêu cầu HTTPS mặc định ra Internet (ưu tiên dùng thư viện `cURL` nếu có, dự phòng dùng `file_get_contents` của PHP).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$url`, `$headers`, `$method` (`GET`/`POST`/`PATCH`/`PUT`/`DELETE`), `$body` (tùy chọn), `$followRedirects` (có đi theo chuyển hướng 302 không), `$timeout` (giây).
     *   - Đầu ra: Mảng `['status' => int, 'body' => string]` chứa mã HTTP và nội dung thô.
     * Gọi đến đâu: Các hàm cURL (`curl_init`, `curl_setopt_array`, `curl_exec`, `curl_getinfo`, `curl_close`) hoặc `stream_context_create`, `file_get_contents`, `http_get_last_response_headers`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1 (nhánh cURL): Cấu hình xác minh chứng chỉ SSL nghiêm ngặt (`VERIFYPEER`, `VERIFYHOST`), đặt timeout, đính body cho `POST`/`PATCH`/`PUT`, thực thi và lấy mã HTTP + body.
     *   - Bước 2 (nhánh dự phòng PHP stream): Khi máy không bật extension cURL, tạo HTTP stream context (vẫn bật kiểm tra SSL và `ignore_errors = true` để đọc được thân phản hồi 4xx/5xx), đọc nội dung rồi tách mã HTTP 3 chữ số từ dòng header đầu tiên.
     *   - Bước 3: Nếu kết nối thất bại hoặc không lấy được mã HTTP hợp lệ thì ném `GitHubException` mã 502.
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
     * Chức năng: Giải mã chuỗi JSON trả về từ HTTP sang mảng kết hợp một cách an toàn (không ném lỗi nếu thân rỗng hoặc không phải JSON).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$body` (chuỗi văn bản phản hồi).
     *   - Đầu ra: Mảng đã giải mã, hoặc mảng rỗng `[]` nếu không giải mã được.
     * Gọi đến đâu: `json_decode()`.
     * Cách hoạt động:
     *   - Gọi `json_decode($body, true)` và chỉ trả về nếu kết quả là mảng; ngược lại trả `[]`.
     *
     * @return array<string, mixed>
     */
    private function decodeJson(string $body): array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
