<?php

declare(strict_types=1);
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class CollaboratorInput
{
    public static function login(string $login): string
    {
        $login = trim($login);
        if (str_starts_with($login, '@')) $login = substr($login, 1);
        if (!preg_match('/\A[a-z0-9][a-z0-9_-]{0,99}\z/i', $login)) throw new GitHubException('Nhập username GitHub hợp lệ, không phải email hoặc URL.', 400);
        return $login;
    }
    public static function target(array $scope, string $login): void
    {
        if (strcasecmp($login, $scope['metadata']['owner']['login'] ?? $scope['owner']) === 0) throw new GitHubException('Không thể thay đổi quyền chủ repository ở đây.', 403);
        if (strcasecmp($login, $scope['viewer']) === 0) throw new GitHubException('Không thể thêm/gỡ chính tài khoản đang quản trị repository.', 403);
    }
    public static function member(array $user): array
    {
        if (!is_string($user['login'] ?? null) || $user['login'] === '') throw new GitHubException('GitHub trả về cộng tác viên thiếu username.', 502);
        $role = is_string($user['role_name'] ?? null) ? $user['role_name'] : '';
        if ($role === '') foreach (['admin' => 'Admin', 'maintain' => 'Maintain', 'push' => 'Write', 'triage' => 'Triage', 'pull' => 'Read'] as $key => $label) if (!empty($user['permissions'][$key])) {$role = $label;break;}
        return ['login' => $user['login'], 'avatarUrl' => is_string($user['avatar_url'] ?? null) ? $user['avatar_url'] : '', 'role' => $role ?: 'Unknown'];
    }
}
