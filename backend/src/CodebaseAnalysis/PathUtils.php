<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Path, language, binary detection, and comment-stripping utilities for codebase analysis.
final class PathUtils
{
    /** @var array<string, true> */
    public const BINARY_EXTENSIONS = [
        'png' => true, 'jpg' => true, 'jpeg' => true, 'gif' => true, 'webp' => true,
        'ico' => true, 'bmp' => true, 'avif' => true, 'tif' => true, 'tiff' => true, 'psd' => true,
        'woff' => true, 'woff2' => true, 'ttf' => true, 'otf' => true, 'eot' => true,
        'pdf' => true, 'zip' => true, 'tar' => true, 'gz' => true, 'tgz' => true,
        'bz2' => true, '7z' => true, 'rar' => true,
        'mp3' => true, 'mp4' => true, 'wav' => true, 'ogg' => true, 'webm' => true,
        'mov' => true, 'avi' => true, 'mkv' => true,
        'exe' => true, 'dll' => true, 'so' => true, 'dylib' => true, 'bin' => true,
        'wasm' => true, 'sqlite' => true, 'db' => true, 'pyc' => true, 'class' => true, 'jar' => true,
    ];

    /** @var array<string, true> */
    public const IGNORED_DIRS = [
        'node_modules' => true,
        'output' => true,
        'target' => true, '.git' => true, '.svn' => true, '.hg' => true, 'target' => true,
        'vendor' => true, 'dist' => true, 'build' => true, '.next' => true,
        '.nuxt' => true, '.cache' => true, '__pycache__' => true, 'coverage' => true,
    ];

    /** @var array<string, string> */
    public const EDGE_TYPE_LABELS = [
        'api-call' => 'API',
        'html-form' => 'Form',
        'php-include' => 'include',
        'php-use' => 'use',
        'php-class' => 'class',
        'php-redirect' => 'redirect',
        'js-import' => 'import',
        'js-call' => 'call',
        'js-fetch' => 'fetch',
        'html-link' => 'link',
        'css-import' => '@import',
        'css-asset' => 'asset',
        'db-fk' => 'FK',
        'db-view' => 'VIEW',
        'sql-ddl' => 'SQL DDL',
        'sql-query' => 'SQL',
    ];

    public static function normalizePath(?string $path): string
    {
        $normalized = str_replace('\\', '/', (string) ($path ?? ''));
        $normalized = ltrim($normalized, '/');
        $parts = explode('/', $normalized);
        $out = [];

        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if ($out !== []) {
                    array_pop($out);
                }
            } else {
                $out[] = $part;
            }
        }

        return implode('/', $out);
    }

    public static function dirname(string $path): string
    {
        $idx = strrpos($path, '/');
        return $idx === false ? '' : substr($path, 0, $idx);
    }

    public static function basename(string $path): string
    {
        $idx = strrpos($path, '/');
        return $idx === false ? $path : substr($path, $idx + 1);
    }

    public static function isBinaryFile(string $filePath): bool
    {
        $base = self::basename($filePath);
        $dot = strrpos($base, '.');
        if ($dot === false || $dot <= 0) {
            return false;
        }
        $ext = strtolower(substr($base, $dot + 1));
        return isset(self::BINARY_EXTENSIONS[$ext]);
    }

    public static function detectLanguage(string $filePath): string
    {
        $base = self::basename($filePath);
        $dot = strrpos($base, '.');
        if ($dot === false || $dot <= 0) {
            return 'other';
        }
        $ext = strtolower(substr($base, $dot + 1));

        return match ($ext) {
            'php', 'phtml', 'inc' => 'php',
            'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx' => 'js',
            'html', 'htm', 'vue', 'svelte' => 'html',
            'css', 'scss', 'sass', 'less' => 'css',
            'sql' => 'sql',
            default => 'other',
        };
    }

    public static function blankPreservingNewlines(string $str): string
    {
        return (string) preg_replace('/[^\n]/', ' ', $str);
    }

    public static function stripComments(string $code, string $lang): string
    {
        if ($lang === 'html') {
            return (string) preg_replace_callback(
                '/<!--.*?-->/s',
                static fn (array $m): string => self::blankPreservingNewlines($m[0]),
                $code,
            );
        }

        // Preserve newlines so regex match byte offsets map 1:1 to original 1-based line numbers
        $noBlock = (string) preg_replace_callback(
            '/\/\*.*?\*\//s',
            static fn (array $m): string => self::blankPreservingNewlines($m[0]),
            $code,
        );

        return (string) preg_replace_callback(
            '/(^|[^:\\\\])(\/\/[^\n]*)/',
            static fn (array $m): string => $m[1] . str_repeat(' ', strlen($m[2])),
            $noBlock,
        );
    }

    public static function lineAt(string $text, int $byteOffset): int
    {
        if ($byteOffset <= 0) {
            return 1;
        }
        $clamped = min($byteOffset, strlen($text));
        return substr_count($text, "\n", 0, $clamped) + 1;
    }

    public static function isExternalUrl(?string $ref): bool
    {
        return preg_match('/^(?:https?|wss?):\/\//i', trim((string) ($ref ?? ''))) === 1;
    }

    public static function cleanRef(string $ref): string
    {
        $trimmed = trim($ref);
        $parts = preg_split('/[?#]/', $trimmed, 2);
        return trim($parts[0] ?? '');
    }

    public static function isIgnoredPath(string $normalizedPath): bool
    {
        if ($normalizedPath === '') {
            return true;
        }
        foreach (explode('/', $normalizedPath) as $segment) {
            if (isset(self::IGNORED_DIRS[$segment])) {
                return true;
            }
        }
        return false;
    }
}
