<?php

declare(strict_types=1);
namespace App\GitHub\Labels;
use App\GitHub\GitHubException;

final class LabelInput
{
    public static function text(string $text, int $max, bool $required = false): string
    {
        $length = preg_match_all('/./us', $text);
        if ($length === false || $length > $max || str_contains($text, "\0") || ($required && trim($text) === '')) {
            throw new GitHubException('Văn bản không hợp lệ hoặc vượt giới hạn ' . $max . ' ký tự.', 400);
        }
        return $text;
    }
    public static function name(string $name): string
    {
        self::text($name, 50, true);
        if (preg_match('/[\x00-\x1f\x7f]/', $name)) throw new GitHubException('Tên label không được chứa ký tự điều khiển.', 400);
        return $name;
    }
    public static function payload(string $name, string $color, string $description): array
    {
        self::name($name);
        self::text($description, 100);
        if (!preg_match('/\A#?([0-9a-f]{6})\z/i', $color, $match)) throw new GitHubException('Màu label phải gồm 6 ký tự hex.', 400);
        return ['name' => $name, 'color' => strtolower($match[1]), 'description' => $description];
    }
    public static function normalize(array $label): array
    {
        if (!is_string($label['name'] ?? null)) throw new GitHubException('GitHub trả về label thiếu tên.', 502);
        return ['name' => $label['name'], 'color' => is_string($label['color'] ?? null) && preg_match('/\A[0-9a-f]{6}\z/i', $label['color']) ? strtolower($label['color']) : '6e7681',
            'description' => is_string($label['description'] ?? null) ? $label['description'] : '', 'archived' => !empty($label['archived_at'])];
    }
}
