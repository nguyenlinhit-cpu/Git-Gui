<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Shared SQL identifier, comment-stripping, dialect-detection, and parenthesis utilities.
final class SqlParserUtils
{
    public const SQL_IDENT_PART = '(?:`[^`]+`|"[^"]+"|[A-Za-z_][A-Za-z0-9_]*)';
    public const SQL_FULL_IDENT = self::SQL_IDENT_PART . '(?:\.' . self::SQL_IDENT_PART . ')?';

    public static function cleanSqlIdent(?string $raw): string
    {
        if ($raw === null || trim($raw) === '') {
            return '';
        }
        $parts = explode('.', trim($raw));
        $last = end($parts);
        return trim((string) preg_replace('/^[`"\[]|[`"\]]$/', '', $last));
    }

    public static function stripSqlComments(string $sql): string
    {
        $noBlock = (string) preg_replace_callback(
            '/\/\*.*?\*\//s',
            static fn (array $m): string => PathUtils::blankPreservingNewlines($m[0]),
            $sql,
        );
        return (string) preg_replace_callback(
            '/--[^\n]*/',
            static fn (array $m): string => str_repeat(' ', strlen($m[0])),
            $noBlock,
        );
    }

    public static function detectSqlDialect(string $sql): string
    {
        if (preg_match('/GENERATED\s+(?:BY\s+DEFAULT|ALWAYS)\s+AS\s+IDENTITY|\bSERIAL\b|\bBIGSERIAL\b|\bTIMESTAMPTZ\b|\\\\connect\b|\\\\set\b|::[a-z]+/i', $sql) === 1) {
            return 'PostgreSQL';
        }
        if (preg_match('/AUTO_INCREMENT|ENGINE\s*=\s*InnoDB|ENGINE\s*=\s*MyISAM|UNSIGNED\b|`[A-Za-z_]/i', $sql) === 1) {
            return 'MySQL';
        }
        return 'SQL';
    }

    /**
     * @return ?array{body: string, endIdx: int}
     */
    public static function extractBalancedParens(string $text, int $openParenIdx): ?array
    {
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $len = strlen($text);

        for ($i = $openParenIdx; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === "'" && !$inDouble) {
                $inSingle = !$inSingle;
                continue;
            }
            if ($ch === '"' && !$inSingle) {
                $inDouble = !$inDouble;
                continue;
            }
            if ($inSingle || $inDouble) {
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    return ['body' => substr($text, $openParenIdx + 1, $i - $openParenIdx - 1), 'endIdx' => $i];
                }
            }
        }
        return null;
    }

    /**
     * @return list<array{text: string, offset: int}>
     */
    public static function splitTopLevelCommas(string $body): array
    {
        $parts = [];
        $depth = 0;
        $start = 0;
        $inSingle = false;
        $len = strlen($body);

        for ($i = 0; $i < $len; $i++) {
            $ch = $body[$i];
            if ($ch === "'") {
                $inSingle = !$inSingle;
                continue;
            }
            if ($inSingle) {
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($ch === ',' && $depth === 0) {
                $parts[] = ['text' => substr($body, $start, $i - $start), 'offset' => $start];
                $start = $i + 1;
            }
        }
        if ($start < $len) {
            $parts[] = ['text' => substr($body, $start), 'offset' => $start];
        }
        return $parts;
    }

    /**
     * @param list<array<string, mixed>> $columns
     */
    public static function hasColumn(array $columns, string $colName): bool
    {
        $target = strtolower($colName);
        foreach ($columns as $c) {
            if (strtolower((string) $c['name']) === $target) {
                return true;
            }
        }
        return false;
    }
}
