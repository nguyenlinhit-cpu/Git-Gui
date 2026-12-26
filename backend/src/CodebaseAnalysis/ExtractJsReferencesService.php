<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Extracts JS/TS module imports, fetch/API calls, WebSocket/SSE/Worker, and navigation references.
final class ExtractJsReferencesService
{
    /** @var array<string, true> */
    private const SKIP_WRAPPER_FNS = [
        'fetch' => true, 'Error' => true, 'setStatus' => true,
        'console' => true, 'log' => true, 'warn' => true, 'error' => true,
    ];

    /**
     * @param callable(string, string, string, int, bool=, array<string, mixed>=): void $push
     */
    public function extract(string $text, callable $push): void
    {
        $this->extractImports($text, $push);
        $this->extractFetchAndWrappers($text, $push);
        $this->extractClientLibraries($text, $push);
        $this->extractNavigation($text, $push);
    }

    private function extractImports(string $text, callable $push): void
    {
        if (preg_match_all('/\b(?:import|export)\s+(?:.*?\s+from\s+)?[\'"]([^\'"]+)[\'"]/s', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'js-import', $m[0][1]);
            }
        }
        if (preg_match_all('/\b(?:import|require)\s*\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'js-import', $m[0][1]);
            }
        }
        if (preg_match_all('/\bnew\s+Worker\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'js-import', $m[0][1]);
            }
        }
    }

    private function extractFetchAndWrappers(string $text, callable $push): void
    {
        // fetch(url, { method }) using balanced call paren slicing
        if (preg_match_all('/\bfetch\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $ep = trim($m[1][0]);
                $callSlice = self::extractBalancedCall($text, $m[0][1]);
                $method = preg_match('/\bmethod\s*:\s*[\'"`]([A-Za-z]+)[\'"`]/i', $callSlice, $methM)
                    ? strtoupper($methM[1])
                    : 'GET';
                $push($ep, 'api', 'api-call', $m[0][1], false, ['method' => $method, 'endpoint' => $ep]);
            }
        }

        // Custom API wrapper calls: api('/api/...', body)
        if (preg_match_all('/\b([A-Za-z_$][A-Za-z0-9_$]*)\s*\(\s*[\'"`](\/api\/[^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $fnName = $m[1][0];
                if (isset(self::SKIP_WRAPPER_FNS[$fnName])) {
                    continue;
                }
                $ep = trim($m[2][0]);
                $callSlice = self::extractBalancedCall($text, $m[0][1], 260);
                $method = $this->inferWrapperMethod($fnName, $callSlice);
                $push($ep, 'api', 'api-call', $m[0][1], false, ['method' => $method, 'endpoint' => $ep]);
            }
        }
    }

    private function extractClientLibraries(string $text, callable $push): void
    {
        if (preg_match_all('/\baxios\.(get|post|put|patch|delete|head)\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[2][0], 'api', 'api-call', $m[0][1], false, ['method' => strtoupper($m[1][0]), 'endpoint' => $m[2][0]]);
            }
        }
        if (preg_match_all('/\$\.(get|post|getJSON)\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $method = strtolower($m[1][0]) === 'post' ? 'POST' : 'GET';
                $push($m[2][0], 'api', 'api-call', $m[0][1], false, ['method' => $method, 'endpoint' => $m[2][0]]);
            }
        }
        if (preg_match_all('/\b(?:ajax|axios)\s*\(\s*\{(.{0,420}?)\}/is', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                if (!preg_match('/\burl\s*:\s*[\'"`]([^\'"`\n]+)[\'"`]/i', $m[1][0], $urlM, PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                $method = preg_match('/\b(?:method|type)\s*:\s*[\'"`]([A-Za-z]+)[\'"`]/i', $m[1][0], $mM)
                    ? strtoupper($mM[1])
                    : 'GET';
                $push($urlM[1][0], 'api', 'api-call', $m[1][1] + $urlM[0][1], false, ['method' => $method, 'endpoint' => $urlM[1][0]]);
            }
        }
        if (preg_match_all('/\.open\s*\(\s*[\'"]([A-Z]+)[\'"]\s*,\s*[\'"`]([^\'"`\n]+)[\'"`]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[2][0], 'api', 'api-call', $m[0][1], false, ['method' => strtoupper($m[1][0]), 'endpoint' => $m[2][0]]);
            }
        }
        if (preg_match_all('/\bnew\s+WebSocket\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'api', 'api-call', $m[0][1], false, ['method' => 'WS', 'endpoint' => $m[1][0]]);
            }
        }
        if (preg_match_all('/\bnew\s+EventSource\s*\(\s*[\'"`]([^\'"`\n]+)[\'"`]/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'api', 'api-call', $m[0][1], false, ['method' => 'SSE', 'endpoint' => $m[1][0]]);
            }
        }
    }

    private function extractNavigation(string $text, callable $push): void
    {
        $patterns = [
            '/\.(?:load)\s*\(\s*[\'"`]([^\'"`${}\n]+)[\'"`]/',
            '/\blocation(?:\.href)?\s*=\s*[\'"`]([^\'"`${}\n]+)[\'"`]/',
            '/\blocation\.(?:replace|assign)\s*\(\s*[\'"`]([^\'"`${}\n]+)[\'"`]/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($matches as $m) {
                    if (PathUtils::isExternalUrl($m[1][0])) {
                        $push($m[1][0], 'api', 'php-redirect', $m[0][1], false, ['method' => 'NAV', 'endpoint' => $m[1][0]]);
                    } elseif (preg_match('/\.(?:php|json|html|htm|js|css)$/i', PathUtils::cleanRef($m[1][0])) === 1) {
                        $push($m[1][0], 'path', 'js-fetch', $m[0][1], false, ['method' => 'NAV', 'endpoint' => $m[1][0]]);
                    }
                }
            }
        }
    }

    private function inferWrapperMethod(string $fnName, string $callSlice): string
    {
        if (preg_match('/\bmethod\s*:\s*[\'"`]([A-Za-z]+)[\'"`]/i', $callSlice, $methM)) {
            return strtoupper($methM[1]);
        }
        $lowerFn = strtolower($fnName);
        if (str_contains($lowerFn, 'post')) {
            return 'POST';
        }
        if (str_contains($lowerFn, 'put')) {
            return 'PUT';
        }
        if (str_contains($lowerFn, 'delete') || str_contains($lowerFn, 'del')) {
            return 'DELETE';
        }
        if (str_contains($lowerFn, 'patch')) {
            return 'PATCH';
        }

        $depth = 0;
        $hasSecondArg = false;
        $sliceLen = strlen($callSlice);
        for ($i = 1; $i < $sliceLen - 1; $i++) {
            $c = $callSlice[$i];
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                $hasSecondArg = true;
                break;
            }
        }

        return ($hasSecondArg && !str_contains($lowerFn, 'get')) ? 'POST' : 'GET';
    }

    private static function extractBalancedCall(string $text, int $startIdx, int $maxLen = 320): string
    {
        $openIdx = strpos($text, '(', $startIdx);
        if ($openIdx === false) {
            return '';
        }
        $depth = 0;
        $end = min(strlen($text), $openIdx + $maxLen);
        for ($i = $openIdx; $i < $end; $i++) {
            if ($text[$i] === '(') {
                $depth++;
            } elseif ($text[$i] === ')') {
                $depth--;
                if ($depth === 0) {
                    return substr($text, $openIdx, $i - $openIdx + 1);
                }
            }
        }
        return substr($text, $openIdx, $end - $openIdx);
    }
}
