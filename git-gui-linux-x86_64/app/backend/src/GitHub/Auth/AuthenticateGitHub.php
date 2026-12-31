<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: AuthenticateGitHub.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Đóng vai trò "quầy lễ tân đăng nhập GitHub" cho toàn bộ ứng dụng Git GUI.
 *    - Hỗ trợ 3 cách đăng nhập:
 *      (a) Đăng nhập bằng trình duyệt qua GitHub CLI (`gh auth login --web`) —
 *          chỉ cần bấm 1 nút là ra mã 8 ký tự (XXXX-XXXX), không cần cấu hình phức tạp.
 *      (b) Đăng nhập bằng trình duyệt qua OAuth Device Flow (dùng Client ID).
 *      (c) Đăng nhập dự phòng bằng Personal Access Token (PAT) do người dùng dán vào.
 *    - Ngoài ra còn kiểm tra trạng thái đã đăng nhập chưa, hủy phiên đang chờ xác nhận,
 *      đồng bộ tên/email sang cấu hình Git toàn máy, và đăng xuất an toàn.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được gọi từ `App\Http\ApiController` thông qua các API:
 *      `GET /api/github/status`, `POST /api/github/login`, `POST /api/github/logout`,
 *      `POST /api/github/device/start`, `POST /api/github/device/poll`,
 *      `POST /api/github/device/cancel`.
 *    - Gọi tới:
 *      + `GitHubApiClient`: gọi API GitHub (xin mã Device Flow, hỏi token, lấy hồ sơ user).
 *      + `GitHubCliClient`: điều khiển lệnh `gh` chạy nền để đăng nhập/đăng xuất.
 *      + `GitHubSessionStore`: lưu và đọc phiên đăng nhập, trạng thái mã đang chờ, Client ID.
 *      + `App\Git\Identity\ConfigureGitIdentity`: lưu tên và email vào `git config --global`.
 *      + `GitHubException`: ném lỗi có mã HTTP chuẩn khi có sự cố.
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Frontend hỏi `status()` để biết người dùng đã đăng nhập hay đang chờ nhập mã.
 *    - Bước 2: Khi người dùng bấm đăng nhập trình duyệt, `startDeviceLogin()` ưu tiên dùng
 *      `gh` nếu máy có sẵn và không bị ép dùng Client ID riêng; nếu không thì gọi OAuth Device Flow
 *      và lưu trạng thái chờ vào `GitHubSessionStore`.
 *    - Bước 3: Frontend gọi lặp `pollDeviceLogin()` vài giây một lần để kiểm tra người dùng
 *      đã bấm Authorize trên trình duyệt chưa. Khi thành công, lưu phiên và (nếu chọn) đồng bộ Git identity.
 *    - Bước 4: Người dùng cũng có thể gọi `login()` bằng PAT trực tiếp, `cancelDeviceLogin()` để hủy,
 *      hoặc `logout()` để xóa sạch phiên đăng nhập.
 * ============================================================================
 */

namespace App\GitHub\Auth;

use App\GitHub\GitHubException;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;

use App\Git\Identity\ConfigureGitIdentity;

/**
 * Nghiệp vụ đăng nhập trình duyệt (ưu tiên GitHub CLI `gh auth login --web`, dự phòng OAuth Device Flow / PAT) và đăng xuất GitHub.
 */
final class AuthenticateGitHub
{
    private readonly GitHubApiClient $client;
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;
    private readonly ?string $defaultClientId;

    /**
     * Chức năng: Khởi tạo dịch vụ xác thực GitHub với các thành phần phụ thuộc (API client, bộ lưu phiên, CLI client, Client ID mặc định).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$client` (tùy chọn), `$store` (tùy chọn), `$defaultClientId` (Client ID cấu hình từ môi trường, tùy chọn), `$cli` (tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `AuthenticateGitHub`).
     * Gọi đến đâu: Khởi tạo mặc định `GitHubApiClient`, `GitHubSessionStore`, `GitHubCliClient` và gọi `$this->store->path()`.
     * Cách hoạt động:
     *   - Bước 1: Nếu không truyền `$client` hoặc `$store` từ ngoài (ví dụ khi chạy thật, không phải test) thì tự tạo mới.
     *   - Bước 2: Cắt khoảng trắng của `$defaultClientId`; nếu rỗng thì gán `null`.
     *   - Bước 3: Tạo `GitHubCliClient` đặt thư mục cấu hình cùng thư mục cha với tệp phiên của `$store`.
     */
    public function __construct(
        ?GitHubApiClient $client = null,
        ?GitHubSessionStore $store = null,
        ?string $defaultClientId = null,
        ?GitHubCliClient $cli = null,
    ) {
        $this->client = $client ?? new GitHubApiClient();
        $this->store = $store ?? new GitHubSessionStore();
        $trimmed = $defaultClientId !== null ? trim($defaultClientId) : '';
        $this->defaultClientId = $trimmed !== '' ? $trimmed : null;
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
    }

    /**
     * Chức năng: Lấy bức tranh toàn cảnh về trạng thái đăng nhập GitHub hiện tại để hiển thị lên giao diện.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng thông tin gồm `authenticated` (đã đăng nhập chưa), `user` (thông tin công khai không gồm token),
     *     `loggedInAt`, `cliAvailable`, `deviceFlowReady`, `hasEnvClientId`, và `pendingDevice` (nếu đang chờ nhập mã).
     * Gọi đến đâu: `$this->store->loadPublic()`, `$this->activePendingDevice()`, `$this->resolveClientId()`, `$this->cli->isAvailable()`.
     * Cách hoạt động:
     *   - Bước 1: Đọc phiên đã lưu an toàn (không chứa token), đọc phiên chờ xác nhận còn hạn, tìm Client ID và kiểm tra máy có `gh` không.
     *   - Bước 2: Chuẩn bị khối dữ liệu chung `$base` (khả năng đăng nhập trình duyệt và thông tin mã đang chờ nếu có).
     *   - Bước 3: Nếu chưa có phiên đăng nhập thì trả về `authenticated => false`; ngược lại trả về `authenticated => true` kèm thông tin user.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $session = $this->store->loadPublic();
        $pending = $this->activePendingDevice();
        $resolvedClientId = $this->resolveClientId(null);
        $cliAvailable = $this->cli->isAvailable();

        $base = [
            'cliAvailable' => $cliAvailable,
            'deviceFlowReady' => $cliAvailable || $resolvedClientId !== null,
            'hasEnvClientId' => $this->defaultClientId !== null,
            'pendingDevice' => $pending === null ? null : [
                'userCode' => $pending['userCode'],
                'verificationUri' => $pending['verificationUri'],
                'expiresAt' => gmdate('c', $pending['expiresAt']),
                'interval' => $pending['interval'],
            ],
        ];

        if ($session === null) {
            return [
                'authenticated' => false,
                'user' => null,
                'loggedInAt' => null,
            ] + $base;
        }

        return [
            'authenticated' => true,
            'user' => $session['user'],
            'loggedInAt' => $session['loggedInAt'] !== '' ? $session['loggedInAt'] : null,
        ] + $base;
    }

    /**
     * Chức năng: Bắt đầu quy trình đăng nhập GitHub bằng trình duyệt (lấy mã 1 lần dạng XXXX-XXXX và đường dẫn xác nhận).
     *   Ưu tiên GitHub CLI (`gh auth login --web`) nếu máy có sẵn `gh`, không thì dùng OAuth Device Flow qua `GITHUB_CLIENT_ID` / Client ID người dùng nhập.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$rawClientId` (Client ID người dùng nhập tay, tùy chọn), `$syncIdentity` (có tự đồng bộ tên/email sang Git sau khi đăng nhập không).
     *   - Đầu ra: Mảng gồm `userCode`, `verificationUri`, `expiresIn`, `expiresAt` (ISO-8601), `interval` (số giây giữa mỗi lần hỏi lại).
     * Gọi đến đâu: `$this->cli->isAvailable()`, `$this->cli->startWebLogin()`, `$this->resolveClientId()`,
     *   `$this->client->requestDeviceCode()`, `$this->store->savePendingDevice()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `$rawClientId` nếu người dùng có nhập — chặn khoảng trắng và ký tự điều khiển để tránh lỗi bảo mật/HTTP.
     *   - Bước 2: Nếu không ép Client ID riêng, không có Client ID môi trường, và máy đã cài `gh`: gọi `startWebLogin()`, lưu trạng thái chờ với `mode = 'cli'` và trả mã về giao diện.
     *   - Bước 3: Nếu không dùng `gh`: tìm Client ID theo thứ tự ưu tiên; không có thì báo lỗi 400 hướng dẫn cài `gh` hoặc nhập Client ID.
     *   - Bước 4: Gọi GitHub OAuth `requestDeviceCode()` với các quyền cần thiết (`repo`, `workflow`, `read:org`, `read:user`, `user:email`), lưu trạng thái chờ (`mode = 'oauth'`) rồi trả thông tin mã cho giao diện.
     *
     * @return array{userCode: string, verificationUri: string, expiresIn: int, expiresAt: string, interval: int}
     */
    public function startDeviceLogin(?string $rawClientId = null, bool $syncIdentity = false): array
    {
        $provided = $rawClientId !== null ? trim($rawClientId) : '';
        // Chặn mọi khoảng trắng hoặc ký tự điều khiển ẩn (ASCII 0x00–0x1F) trong Client ID.
        if ($provided !== '' && preg_match('/[\s\x00-\x1f]/', $provided) === 1) {
            throw new GitHubException('GitHub OAuth Client ID không hợp lệ.', 400);
        }

        // Ưu tiên GitHub CLI khi không ép Client ID riêng -> bấm 1 phát ra mã giống hệt `gh auth login`.
        if ($provided === '' && $this->defaultClientId === null && $this->cli->isAvailable()) {
            $flow = $this->cli->startWebLogin();
            $expiresAt = time() + $flow['expiresIn'];
            $this->store->savePendingDevice([
                'mode' => 'cli',
                'clientId' => '',
                'deviceCode' => '',
                'userCode' => $flow['userCode'],
                'verificationUri' => $flow['verificationUri'],
                'expiresAt' => $expiresAt,
                'interval' => $flow['interval'],
                'syncIdentity' => $syncIdentity,
            ]);

            return [
                'userCode' => $flow['userCode'],
                'verificationUri' => $flow['verificationUri'],
                'expiresIn' => $flow['expiresIn'],
                'expiresAt' => gmdate('c', $expiresAt),
                'interval' => $flow['interval'],
            ];
        }

        $clientId = $this->resolveClientId($provided !== '' ? $provided : null);
        if ($clientId === null) {
            throw new GitHubException(
                'Máy chưa có GitHub CLI (gh) và chưa cấu hình GITHUB_CLIENT_ID. Hãy cài gh hoặc nhập GitHub OAuth Client ID (đã bật Device Flow).',
                400,
            );
        }

        // Xin mã Device Flow từ GitHub kèm phạm vi quyền đọc/ghi repo, workflow, tổ chức và email.
        $flow = $this->client->requestDeviceCode($clientId, 'repo workflow read:org read:user user:email');
        $expiresAt = time() + $flow['expiresIn'];

        $this->store->savePendingDevice([
            'mode' => 'oauth',
            'clientId' => $clientId,
            'deviceCode' => $flow['deviceCode'],
            'userCode' => $flow['userCode'],
            'verificationUri' => $flow['verificationUri'],
            'expiresAt' => $expiresAt,
            'interval' => $flow['interval'],
            'syncIdentity' => $syncIdentity,
        ], $provided !== '' ? $provided : null);

        return [
            'userCode' => $flow['userCode'],
            'verificationUri' => $flow['verificationUri'],
            'expiresIn' => $flow['expiresIn'],
            'expiresAt' => gmdate('c', $expiresAt),
            'interval' => $flow['interval'],
        ];
    }

    /**
     * Chức năng: Hỏi thăm xem người dùng đã hoàn tất bấm "Authorize" trên trình duyệt hay chưa.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$identity` (dịch vụ `ConfigureGitIdentity` dùng để đồng bộ tên/email nếu người dùng đã tích chọn, tùy chọn).
     *   - Đầu ra: Mảng có `status => 'pending'` (kèm `interval`, `expiresAt`) nếu vẫn đang chờ, hoặc `status => 'authorized'` (kèm thông tin `github`) nếu đã đăng nhập xong.
     * Gọi đến đâu: `$this->activePendingDevice()`, `$this->cli->pollWebLogin()`, `$this->client->pollDeviceToken()`,
     *   `$this->saveAuthenticatedProfile()`, `$this->completeLogin()`, `$this->store->savePendingDevice()`, `$this->store->clearPendingDevice()`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra phiên chờ còn hạn không; nếu hết hạn hoặc không có thì ném lỗi 410 để giao diện báo đăng nhập lại.
     *   - Bước 2: Nếu đang chạy theo chế độ `cli`: hỏi `pollWebLogin()`. Có lỗi thì xóa phiên chờ và ném lỗi ra; nếu xong thì lưu phiên với dấu token `'gh-cli'` và xóa phiên chờ.
     *   - Bước 3: Nếu đang chạy theo chế độ `oauth`: hỏi `pollDeviceToken()`. Nếu GitHub báo hết hạn (410) hoặc bị từ chối (403) thì dọn phiên chờ rồi ném lỗi.
     *   - Bước 4: Nếu GitHub báo `pending` thì tiếp tục chờ; nếu báo `slow_down` (hỏi quá nhanh) thì tăng khoảng nghỉ `interval` và lưu lại.
     *   - Bước 5: Khi đã nhận được token thật, gọi `completeLogin()` để lấy thông tin user, lưu phiên và xóa trạng thái chờ.
     *
     * @return array<string, mixed>
     */
    public function pollDeviceLogin(?ConfigureGitIdentity $identity = null): array
    {
        $pending = $this->activePendingDevice();
        if ($pending === null) {
            throw new GitHubException('Phiên đăng nhập trình duyệt đã hết hạn hoặc bị hủy. Hãy bấm đăng nhập lại.', 410);
        }

        // Nhánh 1: Đang đăng nhập qua GitHub CLI (`gh auth login --web`).
        if ($pending['mode'] === 'cli') {
            try {
                $poll = $this->cli->pollWebLogin();
            } catch (GitHubException $ex) {
                $this->store->clearPendingDevice();
                throw $ex;
            }
            if ($poll['status'] === 'pending') {
                return [
                    'status' => 'pending',
                    'interval' => $pending['interval'],
                    'expiresAt' => gmdate('c', $pending['expiresAt']),
                ];
            }

            // Lưu dấu hiệu 'gh-cli' thay vì lưu trực tiếp OAuth token của gh ra file JSON.
            $result = $this->saveAuthenticatedProfile('gh-cli', $poll['user'], $pending['syncIdentity'], $identity);
            $this->store->clearPendingDevice();

            return [
                'status' => 'authorized',
                'github' => $result,
            ];
        }

        // Nhánh 2: Đang đăng nhập qua GitHub OAuth Device Flow trực tiếp.
        try {
            $poll = $this->client->pollDeviceToken($pending['clientId'], $pending['deviceCode']);
        } catch (GitHubException $ex) {
            // Hết hạn (410) hoặc người dùng bấm từ chối (403) -> hủy trạng thái chờ để tránh hỏi lặp vô ích.
            if ($ex->status === 410 || $ex->status === 403) {
                $this->store->clearPendingDevice();
            }
            throw $ex;
        }

        if ($poll['status'] === 'pending') {
            return [
                'status' => 'pending',
                'interval' => $pending['interval'],
                'expiresAt' => gmdate('c', $pending['expiresAt']),
            ];
        }

        if ($poll['status'] === 'slow_down') {
            // GitHub yêu cầu giãn thời gian giữa các lần hỏi; tăng thêm 5 giây nếu GitHub không chỉ rõ.
            $nextInterval = $poll['interval'] ?? ($pending['interval'] + 5);
            $pending['interval'] = $nextInterval;
            $this->store->savePendingDevice($pending);

            return [
                'status' => 'pending',
                'interval' => $nextInterval,
                'expiresAt' => gmdate('c', $pending['expiresAt']),
            ];
        }

        $result = $this->completeLogin($poll['token'], $pending['syncIdentity'], $identity);
        $this->store->clearPendingDevice();

        return [
            'status' => 'authorized',
            'github' => $result,
        ];
    }

    /**
     * Chức năng: Hủy bỏ phiên đăng nhập trình duyệt đang chờ xác nhận.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng `['cancelled' => true]`.
     * Gọi đến đâu: `$this->cli->cancelPending()`, `$this->store->clearPendingDevice()`.
     * Cách hoạt động:
     *   - Bước 1: Dừng tiến trình `gh` đang chạy nền (nếu có) và dọn tệp tạm.
     *   - Bước 2: Xóa trạng thái phiên chờ khỏi tệp `github-device.json` (vẫn giữ lại Client ID đã nhớ nếu có).
     *   - Bước 3: Trả về xác nhận đã hủy.
     *
     * @return array{cancelled: true}
     */
    public function cancelDeviceLogin(): array
    {
        $this->cli->cancelPending();
        $this->store->clearPendingDevice();

        return ['cancelled' => true];
    }

    /**
     * Chức năng: Đăng nhập GitHub trực tiếp bằng Personal Access Token (tùy chọn dự phòng khi không dùng trình duyệt).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$rawToken` (chuỗi token người dùng nhập), `$syncIdentity` (có đồng bộ sang Git config không), `$identity` (tùy chọn).
     *   - Đầu ra: Mảng trạng thái đăng nhập thành công (gồm thông tin user và kết quả đồng bộ identity).
     * Gọi đến đâu: `$this->cli->cancelPending()`, `$this->store->clearPendingDevice()`, `$this->completeLogin()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Cắt khoảng trắng hai đầu; nếu rỗng hoặc chứa khoảng trắng/ký tự điều khiển bên trong thì báo lỗi 400.
     *   - Bước 2: Hủy mọi phiên đăng nhập trình duyệt còn dang dở trước đó.
     *   - Bước 3: Gọi `completeLogin()` để kiểm tra token với GitHub và lưu phiên đăng nhập.
     *
     * @return array<string, mixed>
     */
    public function login(string $rawToken, bool $syncIdentity = false, ?ConfigureGitIdentity $identity = null): array
    {
        $token = trim($rawToken);
        if ($token === '') {
            throw new GitHubException('Vui lòng nhập GitHub Personal Access Token.', 400);
        }
        // Chặn khoảng trắng và ký tự điều khiển để tránh chèn header HTTP trái phép.
        if (preg_match('/[\s\x00-\x1f]/', $token) === 1) {
            throw new GitHubException('Token GitHub không được chứa khoảng trắng hoặc ký tự điều khiển.', 400);
        }

        $this->cli->cancelPending();
        $this->store->clearPendingDevice();

        return $this->completeLogin($token, $syncIdentity, $identity);
    }

    /**
     * Chức năng: Đăng xuất khỏi GitHub và dọn sạch mọi dữ liệu phiên đã lưu trên máy.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Trạng thái sau khi đăng xuất (từ `$this->status()`, lúc này `authenticated => false`).
     * Gọi đến đâu: `$this->cli->logout()`, `$this->store->clear()`, `$this->store->clearPendingDevice()`, `$this->status()`.
     * Cách hoạt động:
     *   - Bước 1: Đăng xuất khỏi GitHub CLI (nếu có) và xóa tệp `hosts.yml` riêng của ứng dụng.
     *   - Bước 2: Xóa tệp lưu phiên chính và xóa trạng thái chờ xác nhận.
     *   - Bước 3: Trả về trạng thái mới nhất để giao diện cập nhật lại nút đăng nhập.
     *
     * @return array<string, mixed>
     */
    public function logout(): array
    {
        $this->cli->logout();
        $this->store->clear();
        $this->store->clearPendingDevice();

        return $this->status();
    }

    /**
     * Chức năng: Hoàn tất bước cuối khi có token thật: gọi GitHub lấy hồ sơ tài khoản rồi lưu xuống đĩa.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token` (access token/PAT), `$syncIdentity` (cờ đồng bộ Git config), `$identity` (`ConfigureGitIdentity|null`).
     *   - Đầu ra: Mảng thông tin phiên đã đăng nhập thành công.
     * Gọi đến đâu: `$this->client->fetchAuthenticatedUser()`, `$this->saveAuthenticatedProfile()`.
     * Cách hoạt động:
     *   - Bước 1: Gọi GitHub REST API `GET /user` bằng `$token` để xác thực token và lấy tên, email, avatar.
     *   - Bước 2: Chuyển kết quả cho `saveAuthenticatedProfile()` để lưu trữ và đồng bộ danh tính Git nếu được yêu cầu.
     *
     * @return array<string, mixed>
     */
    private function completeLogin(string $token, bool $syncIdentity, ?ConfigureGitIdentity $identity): array
    {
        $user = $this->client->fetchAuthenticatedUser($token);

        return $this->saveAuthenticatedProfile($token, $user, $syncIdentity, $identity);
    }

    /**
     * Chức năng: Lưu phiên đăng nhập vào đĩa, đồng bộ tên/email sang cấu hình Git toàn cục (nếu bật), và đóng gói phản hồi trả về frontend.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$tokenMarker` (token thật hoặc chuỗi đánh dấu `'gh-cli'`), `$user` (hồ sơ tài khoản), `$syncIdentity`, `$identity`.
     *   - Đầu ra: Mảng trạng thái đăng nhập đầy đủ (kèm `identitySynced` và `identityHint` nếu không lấy được email).
     * Gọi đến đâu: `$this->store->save()`, `$identity->setGlobal()`, `$this->cli->isAvailable()`, `$this->resolveClientId()`.
     * Cách hoạt động:
     *   - Bước 1: Ghi nhận mốc thời gian đăng nhập hiện tại theo chuẩn UTC (`gmdate('c')`) và lưu phiên vào `GitHubSessionStore`.
     *   - Bước 2: Nếu bật `$syncIdentity` và có `$identity`: nếu tài khoản có email thì ghi vào `git config --global`; ngược lại trả về lời nhắc giải thích email đang ẩn riêng tư.
     *   - Bước 3: Trả về mảng thông tin an toàn (tuyệt đối không trả token ra ngoài).
     *
     * @param array{login: string, name: string, email: ?string, avatarUrl: string, profileUrl: string} $user
     * @return array<string, mixed>
     */
    private function saveAuthenticatedProfile(string $tokenMarker, array $user, bool $syncIdentity, ?ConfigureGitIdentity $identity): array
    {
        $loggedInAt = gmdate('c');
        $this->store->save($tokenMarker, $user, $loggedInAt);

        $identitySynced = false;
        $identityHint = null;
        if ($syncIdentity && $identity !== null) {
            if ($user['email'] !== null) {
                $identity->setGlobal($user['name'], $user['email']);
                $identitySynced = true;
            } else {
                $identityHint = 'Email GitHub đang ở chế độ riêng tư nên chưa tự đồng bộ vào Git config (cần quyền user:email hoặc nhập thủ công ở Cấu hình Repo).';
            }
        }

        return [
            'authenticated' => true,
            'user' => $user,
            'loggedInAt' => $loggedInAt,
            'identitySynced' => $identitySynced,
            'identityHint' => $identityHint,
            'cliAvailable' => $this->cli->isAvailable(),
            'deviceFlowReady' => $this->cli->isAvailable() || $this->resolveClientId(null) !== null,
            'hasEnvClientId' => $this->defaultClientId !== null,
            'pendingDevice' => null,
        ];
    }

    /**
     * Chức năng: Tìm OAuth Client ID hợp lệ theo thứ tự ưu tiên: người dùng truyền trực tiếp -> biến môi trường -> đã lưu trước đó.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$explicit` (Client ID truyền trực tiếp hoặc `null`).
     *   - Đầu ra: Chuỗi Client ID tìm được, hoặc `null` nếu không có nguồn nào.
     * Gọi đến đâu: `$this->store->loadSavedClientId()`.
     * Cách hoạt động:
     *   - Bước 1: Nếu có `$explicit` khác rỗng thì dùng ngay.
     *   - Bước 2: Nếu không, kiểm tra `$this->defaultClientId` (từ môi trường).
     *   - Bước 3: Cuối cùng đọc Client ID đã nhớ từ tệp cấu hình của `GitHubSessionStore`.
     */
    private function resolveClientId(?string $explicit): ?string
    {
        if ($explicit !== null && $explicit !== '') {
            return $explicit;
        }
        if ($this->defaultClientId !== null) {
            return $this->defaultClientId;
        }

        return $this->store->loadSavedClientId();
    }

    /**
     * Chức năng: Lấy thông tin phiên đăng nhập trình duyệt đang chờ nếu nó vẫn còn hạn; nếu đã hết hạn thì tự động dọn dẹp.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng thông tin phiên chờ còn hiệu lực, hoặc `null` nếu không có / đã hết hạn.
     * Gọi đến đâu: `$this->store->loadPendingDevice()`, `$this->cli->cancelPending()`, `$this->store->clearPendingDevice()`.
     * Cách hoạt động:
     *   - Bước 1: Đọc phiên chờ từ `GitHubSessionStore`; nếu không có thì trả `null`.
     *   - Bước 2: So sánh `expiresAt` với thời điểm hiện tại (`time()`). Nếu đã quá hạn thì dừng tiến trình `gh` nền, xóa trạng thái chờ và trả `null`.
     *   - Bước 3: Nếu vẫn còn hạn thì trả về mảng thông tin phiên chờ.
     *
     * @return array{mode: string, clientId: string, deviceCode: string, userCode: string, verificationUri: string, expiresAt: int, interval: int, syncIdentity: bool}|null
     */
    private function activePendingDevice(): ?array
    {
        $pending = $this->store->loadPendingDevice();
        if ($pending === null) {
            return null;
        }
        // Nếu mã xác nhận đã hết hạn thì tự dọn dẹp tiến trình chạy nền và trạng thái lưu tạm.
        if ($pending['expiresAt'] <= time()) {
            $this->cli->cancelPending();
            $this->store->clearPendingDevice();
            return null;
        }

        return $pending;
    }
}
