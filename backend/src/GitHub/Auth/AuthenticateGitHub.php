<?php
/**
 * Làm gì: Quản lý đăng nhập, đăng xuất và thông tin tài khoản GitHub đang dùng.
 * Dùng đến:
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
 */


declare(strict_types=1);



namespace App\GitHub\Auth;

use App\GitHub\GitHubException;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;

use App\Git\Identity\ConfigureGitIdentity;


final class AuthenticateGitHub
{
    private readonly GitHubApiClient $client;
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;
    private readonly ?string $defaultClientId;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để quản lý đăng nhập, đăng xuất và thông tin tài khoản GitHub đang.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
     * Dùng đến:
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
     * Làm gì: Đọc trạng thái đăng nhập GitHub để hiển thị.
     * Cách làm:
     * 1. Đọc tài khoản đã lưu và lần xác nhận đang chờ nếu còn hạn.
     * 2. Kiểm tra cách đăng nhập và các lựa chọn có thể.
     * 3. Gom thông tin công khai, không đưa mã truy cập bí mật ra giao diện.
     * Dùng đến:
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
     * Làm gì: Bắt đầu đăng nhập GitHub bằng mã xác nhận trên trình duyệt.
     * Cách làm:
     * 1. Kiểm tra lựa chọn ứng dụng và dọn lần đăng nhập trước.
     * 2. Ưu tiên gh nếu có; nếu không thì xin mã xác nhận trực tiếp từ GitHub.
     * 3. Ghi nhớ lần đăng nhập đang chờ cùng thời hạn để giao diện kiểm tra tiếp.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
     * Làm gì: Kiểm tra người dùng đã chấp nhận đăng nhập GitHub chưa.
     * Cách làm:
     * 1. Đọc lần đăng nhập đang chờ và kiểm tra còn hạn.
     * 2. Hỏi gh hoặc GitHub theo cách đã bắt đầu.
     * 3. Nếu đã được chấp nhận thì lưu tài khoản; nếu chưa thì cập nhật thời gian chờ.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
     * Làm gì: Hủy bỏ phiên đăng nhập trình duyệt đang chờ xác nhận.
     * Cách làm:
     * 1. Dừng tiến trình gh đang chạy nền (nếu có) và dọn tệp tạm.
     * 2. Xóa trạng thái phiên chờ khỏi tệp github-device.json (vẫn giữ lại Client ID đã nhớ nếu có).
     * 3. Đưa ra kết quả xác nhận đã hủy.
     * Dùng đến:
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
     * Làm gì: Đăng nhập bằng mã truy cập GitHub do người dùng nhập.
     * Cách làm:
     * 1. Bỏ khoảng trắng và từ chối mã rỗng hoặc không đúng dạng.
     * 2. Nhờ GitHub xác nhận tài khoản của mã truy cập.
     * 3. Lưu thông tin đăng nhập và đồng bộ tên, email Git nếu người dùng chọn.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
     * Làm gì: Đăng xuất khỏi GitHub và dọn sạch mọi dữ liệu phiên đã lưu trên máy.
     * Cách làm:
     * 1. Đăng xuất khỏi GitHub CLI (nếu có) và xóa tệp hosts.yml riêng của ứng dụng.
     * 2. Xóa tệp lưu phiên chính và xóa trạng thái chờ xác nhận.
     * 3. Đưa ra kết quả trạng thái mới nhất để giao diện cập nhật lại nút đăng nhập.
     * Dùng đến:
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
     * Làm gì: Hoàn tất bước cuối khi có mã truy cập thật: gọi GitHub lấy hồ sơ tài khoản rồi lưu xuống đĩa.
     *
     * @return array<string, mixed>
     */
    private function completeLogin(string $token, bool $syncIdentity, ?ConfigureGitIdentity $identity): array
    {
        $user = $this->client->fetchAuthenticatedUser($token);

        return $this->saveAuthenticatedProfile($token, $user, $syncIdentity, $identity);
    }

    /**
     * Làm gì: Lưu tài khoản vừa đăng nhập và chuẩn bị thông tin hiển thị.
     * Cách làm:
     * 1. Lưu mã truy cập, hồ sơ và thời điểm đăng nhập vào nơi riêng trên máy.
     * 2. Nếu được yêu cầu thì cập nhật tên và email cho Git.
     * 3. Gom trạng thái đăng nhập công khai cùng cảnh báo nếu phần đồng bộ chưa xong.
     * Dùng đến:
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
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
     * Làm gì: Chọn mã ứng dụng dùng cho lần đăng nhập bằng trình duyệt.
     * Cách làm:
     * 1. Ưu tiên mã người dùng vừa nhập.
     * 2. Nếu chưa có thì thử cài đặt của máy, sau đó đến mã đã lưu từ lần trước.
     * Dùng đến:
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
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
     * Làm gì: Đọc lần đăng nhập đang chờ nếu vẫn còn thời gian xác nhận.
     * Cách làm:
     * 1. Tìm thông tin lần đăng nhập đã lưu.
     * 2. Nếu đã hết hạn thì dọn trạng thái cũ, nếu chưa thì giữ để kiểm tra tiếp.
     * Dùng đến:
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
