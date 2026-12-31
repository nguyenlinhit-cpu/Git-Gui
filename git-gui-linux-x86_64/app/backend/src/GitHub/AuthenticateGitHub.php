<?php

declare(strict_types=1);

namespace App\GitHub;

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
     * Bắt đầu đăng nhập bằng trình duyệt: ưu tiên GitHub CLI (`gh auth login --web`) nếu máy có sẵn `gh`,
     * không thì dùng OAuth Device Flow qua `GITHUB_CLIENT_ID` / Client ID người dùng nhập.
     *
     * @return array{userCode: string, verificationUri: string, expiresIn: int, expiresAt: string, interval: int}
     */
    public function startDeviceLogin(?string $rawClientId = null, bool $syncIdentity = false): array
    {
        $provided = $rawClientId !== null ? trim($rawClientId) : '';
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
     * Kiểm tra người dùng đã bấm Authorize trên trình duyệt hay chưa.
     *
     * @return array<string, mixed>
     */
    public function pollDeviceLogin(?ConfigureGitIdentity $identity = null): array
    {
        $pending = $this->activePendingDevice();
        if ($pending === null) {
            throw new GitHubException('Phiên đăng nhập trình duyệt đã hết hạn hoặc bị hủy. Hãy bấm đăng nhập lại.', 410);
        }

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

            $result = $this->saveAuthenticatedProfile('gh-cli', $poll['user'], $pending['syncIdentity'], $identity);
            $this->store->clearPendingDevice();

            return [
                'status' => 'authorized',
                'github' => $result,
            ];
        }

        try {
            $poll = $this->client->pollDeviceToken($pending['clientId'], $pending['deviceCode']);
        } catch (GitHubException $ex) {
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
     * @return array{cancelled: true}
     */
    public function cancelDeviceLogin(): array
    {
        $this->cli->cancelPending();
        $this->store->clearPendingDevice();

        return ['cancelled' => true];
    }

    /**
     * Đăng nhập trực tiếp bằng Personal Access Token (tùy chọn dự phòng).
     *
     * @return array<string, mixed>
     */
    public function login(string $rawToken, bool $syncIdentity = false, ?ConfigureGitIdentity $identity = null): array
    {
        $token = trim($rawToken);
        if ($token === '') {
            throw new GitHubException('Vui lòng nhập GitHub Personal Access Token.', 400);
        }
        if (preg_match('/[\s\x00-\x1f]/', $token) === 1) {
            throw new GitHubException('Token GitHub không được chứa khoảng trắng hoặc ký tự điều khiển.', 400);
        }

        $this->cli->cancelPending();
        $this->store->clearPendingDevice();

        return $this->completeLogin($token, $syncIdentity, $identity);
    }

    /**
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
     * @return array<string, mixed>
     */
    private function completeLogin(string $token, bool $syncIdentity, ?ConfigureGitIdentity $identity): array
    {
        $user = $this->client->fetchAuthenticatedUser($token);

        return $this->saveAuthenticatedProfile($token, $user, $syncIdentity, $identity);
    }

    /**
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
     * @return array{mode: string, clientId: string, deviceCode: string, userCode: string, verificationUri: string, expiresAt: int, interval: int, syncIdentity: bool}|null
     */
    private function activePendingDevice(): ?array
    {
        $pending = $this->store->loadPendingDevice();
        if ($pending === null) {
            return null;
        }
        if ($pending['expiresAt'] <= time()) {
            $this->cli->cancelPending();
            $this->store->clearPendingDevice();
            return null;
        }

        return $pending;
    }
}
