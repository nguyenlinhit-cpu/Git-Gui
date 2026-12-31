<?php

declare(strict_types=1);
namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class ForkInput
{
    public static function login(string $value): string
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $value)) throw new GitHubException('Tài khoản đích của fork không hợp lệ.', 400);
        return $value;
    }

    public static function name(string $value): string
    {
        $value = trim($value);
        if (!preg_match('/\A[A-Za-z0-9_.-]{1,100}\z/', $value) || in_array($value, ['.', '..'], true)) throw new GitHubException('Tên fork phải có 1–100 ký tự: chữ ASCII, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        return $value;
    }

    public static function description(string $value): string
    {
        $length = preg_match_all('/./us', $value);
        if ($length === false || $length > 350 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) throw new GitHubException('Mô tả fork phải là UTF-8, tối đa 350 ký tự và không chứa ký tự điều khiển.', 400);
        return trim($value);
    }
}
