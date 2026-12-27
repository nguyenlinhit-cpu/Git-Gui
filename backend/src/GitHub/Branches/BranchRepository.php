<?php

declare(strict_types=1);
namespace App\GitHub\Branches;

use App\GitHub\GitHubApiClient;
use App\GitHub\GitHubCliClient;
use App\GitHub\GitHubSessionStore;
use App\GitHub\GitHubException;

final class BranchRepository
{
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    public function open(string $owner, string $repo, bool $write = false): array
    {
        if (!preg_match('/\A[A-Za-z0-9-]+\z/', $owner) || !preg_match('/\A[A-Za-z0-9_.-]+\z/', $repo) || in_array($repo, ['.', '..'], true)) {
            throw new GitHubException('Tài khoản hoặc tên repo không hợp lệ.', 400);
        }
        $token = $this->store->loadToken();
        if ($token === 'gh-cli') $token = ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->readAuthToken();
        if (!$token) throw new GitHubException('Hãy đăng nhập lại GitHub để quản lý nhánh.', 401);
        $path = 'repos/' . rawurlencode($owner) . '/' . rawurlencode($repo);
        $metadata = $this->client->getJson($token, $path);
        $canWrite = !empty($metadata['permissions']['push']) || !empty($metadata['permissions']['admin']);
        if ($write && (!$canWrite || !empty($metadata['archived']))) {
            throw new GitHubException('Không có quyền ghi nhánh hoặc repository đang được lưu trữ (archived).', 403);
        }
        return ['path' => $path, 'token' => $token, 'metadata' => $metadata, 'canWrite' => $canWrite && empty($metadata['archived'])];
    }

    public static function validateName(string $name): string
    {
        if ($name === '' || strlen($name) > 1024 || $name === '@' || str_starts_with($name, '-')
            || preg_match('/[\x00-\x20\x7f~^:?*\[\\\\]/u', $name) !== 0
            || str_contains($name, '..') || str_contains($name, '@{') || str_contains($name, '//')
            || str_starts_with($name, '/') || str_ends_with($name, '/') || str_ends_with($name, '.')) {
            throw new GitHubException('Tên nhánh không hợp lệ. Không dùng khoảng trắng hoặc ký tự đặc biệt của Git.', 400);
        }
        foreach (explode('/', $name) as $part) {
            if (str_starts_with($part, '.') || str_ends_with($part, '.lock')) throw new GitHubException('Tên nhánh không được có phần bắt đầu bằng dấu chấm hoặc kết thúc bằng .lock.', 400);
        }
        return $name;
    }

    public function branch(array $scope, string $name): array
    {
        self::validateName($name);
        $data = $this->get($scope, 'branches/' . rawurlencode($name));
        if (!is_string($data['name'] ?? null) || $data['name'] !== $name
            || !is_string($data['commit']['sha'] ?? null) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $data['commit']['sha'])) {
            throw new GitHubException('GitHub trả về thông tin nhánh không hợp lệ. Hãy tải lại danh sách.', 502);
        }
        return $data;
    }

    public function get(array $scope, string $suffix): array
    {
        return $this->client->getJson($scope['token'], $scope['path'] . '/' . $suffix);
    }

    public function write(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        if (!$scope['canWrite']) throw new GitHubException('Không có quyền sửa nhánh.', 403);
        $result = $this->client->mutateJson($scope['token'], $scope['path'] . ($suffix === '' ? '' : '/' . $suffix), $method, $payload);
        error_log('Git GUI: GitHub branch operation completed (' . $method . ').');
        return $result;
    }
}
