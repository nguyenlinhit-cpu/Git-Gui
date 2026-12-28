<?php

declare(strict_types=1);
namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;

final class ParseSearch
{
    public function run(string $input): array
    {
        $value = trim($input);
        if ($value === '' || strlen($value) > 250 || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new GitHubException('Nhập tên hoặc link GitHub hợp lệ.', 400);
        $isUrl = preg_match('~^(?:https?://|(?:www\.)?github\.com/)~i', $value) === 1;
        if ($isUrl) {
            $url = parse_url(preg_match('~^https?://~i', $value) ? $value : 'https://' . $value);
            if (!is_array($url) || !in_array(strtolower($url['host'] ?? ''), ['github.com', 'www.github.com'], true) || isset($url['user']) || isset($url['pass']) || isset($url['port'])) throw new GitHubException('Chỉ hỗ trợ link tài khoản hoặc repository trên github.com.', 400);
            $value = trim($url['path'] ?? '', '/');
        }
        if (str_contains($value, '/')) {
            $parts = explode('/', $value);
            if (count($parts) !== 2 || !self::login($parts[0])) throw new GitHubException('Dùng link repo hoặc owner/repo.', 400);
            $repo = preg_replace('/\.git$/i', '', $parts[1]);
            if (!preg_match('/\A[A-Za-z0-9_.-]+\z/', $repo) || in_array($repo, ['.', '..'], true)) throw new GitHubException('Tên repository không hợp lệ.', 400);
            return ['kind' => 'repo', 'owner' => $parts[0], 'repo' => $repo];
        }
        if ($isUrl || str_starts_with($value, '@')) {
            $login = ltrim($value, '@');
            if (!self::login($login) || str_starts_with($value, '@@')) throw new GitHubException('Username GitHub không hợp lệ.', 400);
            return ['kind' => 'user', 'login' => $login];
        }
        if (!preg_match('/\A[\pL\pN_. -]+\z/u', $value)) throw new GitHubException('Nhập tên repo, username hoặc link GitHub hợp lệ.', 400);
        return ['kind' => 'search', 'query' => $value];
    }

    public static function login(string $value): bool
    {
        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $value) === 1;
    }
}
