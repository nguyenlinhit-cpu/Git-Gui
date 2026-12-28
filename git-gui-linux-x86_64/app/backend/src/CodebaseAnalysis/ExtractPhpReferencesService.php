<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Extracts PHP includes, redirects, outbound HTTP/cURL calls, and namespace/class references.
final class ExtractPhpReferencesService
{
    /**
     * @param callable(string, string, string, int, bool=, array<string, mixed>=): void $push
     */
    public function extract(string $text, callable $push): void
    {
        $this->extractIncludes($text, $push);
        $this->extractRedirects($text, $push);
        $this->extractOutboundHttp($text, $push);
        $this->extractSymbols($text, $push);
    }

    private function extractIncludes(string $text, callable $push): void
    {
        // Supports __DIR__, dirname(__DIR__[, N]), DOCUMENT_ROOT, DIRECTORY_SEPARATOR
        $pattern = '/\b(?:require|require_once|include|include_once)\b([^;\n]+)/i';
        if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        foreach ($matches as $m) {
            $expr = $m[1][0];
            if (!preg_match_all('/[\'"]([^\'"]+)[\'"]/', $expr, $strMatches)) {
                continue;
            }
            $parts = array_values(array_filter(
                $strMatches[1],
                static fn (string $p): bool => $p !== 'DOCUMENT_ROOT',
            ));
            if ($parts === []) {
                continue;
            }

            $target = implode(str_contains($expr, 'DIRECTORY_SEPARATOR') ? '/' : '', $parts);
            if (preg_match('/dirname\s*\(\s*__DIR__(?:\s*,\s*(\d+))?\s*\)/i', $expr, $dirUp)) {
                $levels = max(1, isset($dirUp[1]) && $dirUp[1] !== '' ? (int) $dirUp[1] : 1);
                $target = str_repeat('../', $levels) . ltrim($target, '/');
            } elseif (preg_match('/DOCUMENT_ROOT/i', $expr) === 1) {
                $target = '/' . ltrim($target, '/');
            }
            $push($target, 'path', 'php-include', $m[0][1]);
        }
    }

    private function extractRedirects(string $text, callable $push): void
    {
        $pattern = '/\bheader\s*\(\s*[\'"]\s*Location\s*:\s*([^\'"]*)[\'"](?:\s*\.\s*(?:[A-Z_][A-Z0-9_]*|\$[A-Za-z_][A-Za-z0-9_]*)\s*\.\s*[\'"]([^\'"]+)[\'"])?/i';
        if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        foreach ($matches as $m) {
            $rawLoc = trim(($m[2][0] ?? '') !== '' ? $m[2][0] : ($m[1][0] ?? ''));
            if ($rawLoc === '') {
                continue;
            }
            if (PathUtils::isExternalUrl($rawLoc)) {
                $push($rawLoc, 'api', 'php-redirect', $m[0][1], false, ['method' => 'REDIRECT', 'endpoint' => $rawLoc]);
            } elseif (preg_match('/\.(?:php|html|htm)$/i', PathUtils::cleanRef($rawLoc)) === 1 || str_starts_with($rawLoc, '/')) {
                $push($rawLoc, 'path', 'php-redirect', $m[0][1], false, ['method' => 'REDIRECT', 'endpoint' => $rawLoc]);
            }
        }
    }

    private function extractOutboundHttp(string $text, callable $push): void
    {
        $curlPatterns = [
            '/\bcurl_init\s*\(\s*[\'"](https?:\/\/[^\'"]+|\/[^\'"]+)[\'"]\s*\)/i',
            '/\bcurl_setopt\s*\([^,]+,\s*CURLOPT_URL\s*,\s*[\'"](https?:\/\/[^\'"]+|\/[^\'"]+)[\'"]/i',
        ];
        foreach ($curlPatterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($matches as $m) {
                    $push($m[1][0], 'api', 'api-call', $m[0][1], false, [
                        'method' => 'CURL ' . $this->detectCurlMethod($text, $m[0][1]),
                        'endpoint' => $m[1][0],
                    ]);
                }
            }
        }

        if (preg_match_all('/\bfile_get_contents\s*\(\s*[\'"](https?:\/\/[^\'"]+)[\'"]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'api', 'api-call', $m[0][1], false, ['method' => 'GET', 'endpoint' => $m[1][0]]);
            }
        }
        if (preg_match_all('/->\s*(get|post|put|patch|delete|request)\s*\(\s*(?:[\'"]([A-Z]+)[\'"]\s*,\s*)?[\'"](https?:\/\/[^\'"]+|\/api\/[^\'"]+)[\'"]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $method = ($m[2][0] ?? '') !== '' ? $m[2][0] : ($m[1][0] !== '' ? $m[1][0] : 'GET');
                $push($m[3][0], 'api', 'api-call', $m[0][1], false, ['method' => strtoupper($method), 'endpoint' => $m[3][0]]);
            }
        }
    }

    private function extractSymbols(string $text, callable $push): void
    {
        if (preg_match_all('/^[ \t]*use\s+([A-Za-z0-9_\\\\]+)\\\\\{([^}]+)\}\s*;/m', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $bracePos = strpos($m[0][0], '{');
                $baseIdx = $m[0][1] + ($bracePos === false ? 0 : $bracePos) + 1;
                $cursor = 0;
                foreach (explode(',', $m[2][0]) as $item) {
                    $clsParts = preg_split('/\s+as\s+/i', trim($item), 2);
                    $cls = trim($clsParts[0] ?? '');
                    if ($cls !== '') {
                        $push($m[1][0] . '\\' . $cls, 'symbol', 'php-use', $baseIdx + $cursor);
                    }
                    $cursor += strlen($item) + 1;
                }
            }
        }
        if (preg_match_all('/^[ \t]*use\s+(?:function\s+|const\s+)?([A-Za-z0-9_\\\\]+)(?:\s+as\s+[A-Za-z0-9_]+)?\s*;/m', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'symbol', 'php-use', $m[0][1]);
            }
        }
        if (preg_match_all('/\b(?:extends|implements|new)\s+\\\\?([A-Za-z_][A-Za-z0-9_\\\\]*)/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'symbol', 'php-class', $m[0][1]);
            }
        }
        if (preg_match_all('/\b([A-Z][A-Za-z0-9_]+)::[A-Za-z_]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'symbol', 'php-class', $m[0][1]);
            }
        }
    }

    private function detectCurlMethod(string $text, int $idx): string
    {
        $start = max(0, $idx - 120);
        $slice = substr($text, $start, ($idx + 320) - $start);
        if (preg_match('/CURLOPT_CUSTOMREQUEST\s*,\s*[\'"]([A-Z]+)[\'"]/i', $slice, $custom)) {
            return strtoupper($custom[1]);
        }
        if (preg_match('/CURLOPT_POST\s*,\s*(?:true|1)/i', $slice) === 1 || preg_match('/CURLOPT_POSTFIELDS/i', $slice) === 1) {
            return 'POST';
        }
        return 'GET';
    }
}
