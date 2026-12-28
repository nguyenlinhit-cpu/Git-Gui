<?php

declare(strict_types=1);
namespace App\GitHub\Forks;
use App\GitHub\GitHubApiClient;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class ForkRepository
{
    public function __construct(
        private readonly RepositoryAccess $access = new RepositoryAccess(),
        private readonly GitHubApiClient $client = new GitHubApiClient(),
    ) {}

    public function open(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        $source = $scope['metadata'];
        if (!is_int($source['id'] ?? null) || $source['id'] < 1) throw new GitHubException('GitHub trả về repo nguồn thiếu ID hợp lệ.', 502);
        if (isset($source['description']) && !is_string($source['description'])) throw new GitHubException('GitHub trả về mô tả repo nguồn không hợp lệ.', 502);
        $user = $this->client->getJson($scope['token'], 'user');
        $viewer = $user['login'] ?? null;
        if (!is_string($viewer) || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $viewer)) throw new GitHubException('Không xác minh được tài khoản GitHub đang đăng nhập.', 502);
        $sourceOwner = $source['owner']['login'] ?? $owner;
        if (!is_string($sourceOwner)) throw new GitHubException('GitHub trả về chủ repo không hợp lệ.', 502);
        if (strcasecmp($viewer, $sourceOwner) === 0) throw new GitHubException('Đây là repository của bạn; không thể fork về cùng tài khoản.', 403);
        if (!empty($source['disabled']) || (!empty($source['private']) && ($source['allow_forking'] ?? null) === false)) throw new GitHubException('Repository này không cho phép fork.', 403);
        return $scope + ['forkViewer' => $viewer, 'sourceOwner' => $sourceOwner];
    }

    public function destinations(array $scope): array
    {
        $owners = [['login' => $scope['forkViewer'], 'type' => 'User']];
        $warning = null;
        try {
            for ($page = 1; ; $page++) {
                $memberships = $this->client->getJson($scope['token'], 'user/memberships/orgs?state=active&per_page=100&page=' . $page);
                if (!array_is_list($memberships)) throw new GitHubException('GitHub trả về danh sách tổ chức không hợp lệ.', 502);
                foreach ($memberships as $membership) {
                    if (!is_array($membership) || !is_string($membership['organization']['login'] ?? null)) throw new GitHubException('GitHub trả về tổ chức thiếu username.', 502);
                    $login = ForkInput::login($membership['organization']['login']);
                    if (($membership['state'] ?? null) === 'active' && strcasecmp($login, $scope['sourceOwner']) !== 0) $owners[] = ['login' => $login, 'type' => 'Organization'];
                }
                if (count($memberships) < 100) break;
            }
        } catch (GitHubException $error) {
            if (!in_array($error->status, [403, 404], true)) throw $error;
            $warning = 'Không tải được tổ chức: ' . $error->getMessage() . ' Bạn vẫn có thể fork về tài khoản cá nhân.';
            error_log('Git GUI: Fork organization options unavailable (HTTP ' . $error->status . ').');
        }
        return ['owners' => $owners, 'warning' => $warning];
    }

    public function find(array $scope, string $owner, string $name): ?array
    {
        try { return $this->client->getJson($scope['token'], 'repos/' . rawurlencode($owner) . '/' . rawurlencode($name)); }
        catch (GitHubException $error) { if ($error->status === 404) return null; throw $error; }
    }

    public function target(array $raw, array $scope, string $owner, string $name, bool $checkNetwork = true): array
    {
        if (!is_int($raw['id'] ?? null) || $raw['id'] < 1 || ($raw['fork'] ?? false) !== true || !is_string($raw['owner']['login'] ?? null) || !is_string($raw['name'] ?? null)
            || strcasecmp($raw['owner']['login'], $owner) !== 0 || strcasecmp($raw['name'], $name) !== 0) throw new GitHubException('Tên đích đã tồn tại hoặc GitHub trả về fork không khớp. Không thay đổi repo hiện có.', 409);
        $source = $scope['metadata'];
        $rootId = $source['source']['id'] ?? $source['id'];
        if ($checkNetwork && ($raw['source']['id'] ?? null) !== $rootId && ($raw['parent']['id'] ?? null) !== $source['id']) throw new GitHubException('Repository đích không phải fork của nguồn đã chọn. Không thay đổi repo này.', 409);
        return ['id' => $raw['id'], 'owner' => $raw['owner']['login'], 'name' => $raw['name'], 'defaultBranch' => is_string($raw['default_branch'] ?? null) ? $raw['default_branch'] : ''];
    }

    public function create(array $scope, array $payload): array
    {
        $result = $this->client->mutateJson($scope['token'], $scope['path'] . '/forks', 'POST', $payload, successStatuses: [202]);
        error_log('Git GUI: Fork request accepted.');
        return $result['data'];
    }

    public function describe(array $scope, array $target, string $description): void
    {
        $this->client->mutateJson($scope['token'], 'repos/' . rawurlencode($target['owner']) . '/' . rawurlencode($target['name']), 'PATCH', ['description' => $description]);
        error_log('Git GUI: Fork description updated.');
    }

    public function ready(array $scope, array $target): bool
    {
        if ($target['defaultBranch'] === '') return false;
        try {
            $ref = $this->client->getJson($scope['token'], 'repos/' . rawurlencode($target['owner']) . '/' . rawurlencode($target['name']) . '/git/ref/heads/' . rawurlencode($target['defaultBranch']));
            if (!is_string($ref['object']['sha'] ?? null) || $ref['object']['sha'] === '') throw new GitHubException('GitHub trả về nhánh fork chưa hợp lệ.', 502);
            return true;
        } catch (GitHubException $error) {
            if (in_array($error->status, [404, 409], true)) return false;
            throw $error;
        }
    }
}
