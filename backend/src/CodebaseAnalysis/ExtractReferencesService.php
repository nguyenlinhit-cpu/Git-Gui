<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Orchestrates reference extraction across PHP, JS, HTML, CSS, and inline script/style blocks.
final class ExtractReferencesService
{
    private readonly ExtractPhpReferencesService $phpExtractor;
    private readonly ExtractJsReferencesService $jsExtractor;

    public function __construct(
        ?ExtractPhpReferencesService $phpExtractor = null,
        ?ExtractJsReferencesService $jsExtractor = null,
    ) {
        $this->phpExtractor = $phpExtractor ?? new ExtractPhpReferencesService();
        $this->jsExtractor = $jsExtractor ?? new ExtractJsReferencesService();
    }

    /**
     * @return list<array{raw: string, kind: string, edgeType: string, line: int, method: ?string, endpoint: string}>
     */
    public function extract(string $content, string $lang, int $lineOffset = 0): array
    {
        if ($content === '') {
            return [];
        }

        $refs = [];
        $seen = [];
        $text = PathUtils::stripComments($content, $lang);

        $push = static function (
            string $raw,
            string $kind,
            string $edgeType,
            int $indexOrLine,
            bool $isLine = false,
            array $extra = [],
        ) use (&$refs, &$seen, $text, $lineOffset): void {
            $trimmed = trim($raw);
            if ($trimmed === '' || self::isIgnoredScheme($trimmed)) {
                return;
            }
            if ($kind === 'path' && (PathUtils::isExternalUrl($trimmed) || str_starts_with($trimmed, '//'))) {
                return;
            }

            $cleaned = match ($kind) {
                'symbol' => $trimmed,
                'api' => self::normalizeEndpoint($trimmed),
                default => PathUtils::cleanRef($trimmed),
            };
            $endpoint = isset($extra['endpoint']) && $extra['endpoint'] !== '' ? (string) $extra['endpoint'] : $trimmed;
            if ($cleaned === '' && !PathUtils::isExternalUrl($endpoint)) {
                return;
            }

            $line = $isLine ? $indexOrLine : ($lineOffset + PathUtils::lineAt($text, max(0, $indexOrLine)));
            $method = isset($extra['method']) && $extra['method'] !== null && $extra['method'] !== ''
                ? strtoupper((string) $extra['method'])
                : null;
            $key = "{$kind}:{$endpoint}:" . ($method ?? '') . ":{$line}";
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;

            $refs[] = [
                'raw' => $cleaned !== '' ? $cleaned : $endpoint,
                'kind' => $kind,
                'edgeType' => $edgeType,
                'line' => $line,
                'method' => $method,
                'endpoint' => $endpoint,
            ];
        };

        if ($lang === 'php') {
            $this->phpExtractor->extract($text, $push);
            $this->extractHtmlTags($text, $push);
            $this->extractInlineBlocks($text, $lineOffset, $push);
        } elseif ($lang === 'js') {
            $this->jsExtractor->extract($text, $push);
        } elseif ($lang === 'html') {
            $this->extractHtmlTags($text, $push);
            $this->extractInlineBlocks($text, $lineOffset, $push);
        } elseif ($lang === 'css') {
            $this->extractCssRefs($text, $push);
        }

        return $refs;
    }

    private function extractHtmlTags(string $text, callable $push): void
    {
        if (preg_match_all('/<form\b([^>]*)>/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $attrs = $m[1][0];
                if (!preg_match('/\baction\s*=\s*[\'"]([^\'"]+)[\'"]/i', $attrs, $actM)) {
                    continue;
                }
                $raw = $actM[1];
                if (str_contains($raw, '{{')) {
                    continue;
                }
                if (str_contains($raw, '<?')) {
                    $raw = trim((string) preg_replace('/<\?(?:php|=)?.*?\?>/is', '', $raw));
                }
                if ($raw === '') {
                    continue;
                }
                $method = preg_match('/\bmethod\s*=\s*[\'"]([A-Za-z]+)[\'"]/i', $attrs, $methM)
                    ? strtoupper($methM[1])
                    : 'GET';
                $push($raw, 'api', 'html-form', $m[0][1], false, ['method' => $method, 'endpoint' => $raw]);
            }
        }

        if (preg_match_all('/<(?:script|link|iframe|img|source|a)\b[^>]*(?:src|href)\s*=\s*[\'"]([^\'"]+)[\'"]/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $raw = $m[1][0];
                if (str_contains($raw, '{{')) {
                    continue;
                }
                if (str_contains($raw, '<?')) {
                    $raw = trim((string) preg_replace('/<\?(?:php|=)?.*?\?>/is', '', $raw));
                }
                if ($raw === '') {
                    continue;
                }
                $push($raw, 'path', 'html-link', $m[0][1]);
            }
        }
    }

    private function extractInlineBlocks(string $text, int $lineOffset, callable $push): void
    {
        $blocks = [
            ['/<script\b[^>]*>(.*?)<\/script>/is', 'js'],
            ['/<style\b[^>]*>(.*?)<\/style>/is', 'css'],
        ];
        foreach ($blocks as [$pattern, $blockLang]) {
            if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches as $blk) {
                $gtPos = strpos($blk[0][0], '>');
                $startLine = $lineOffset + PathUtils::lineAt($text, $blk[0][1] + ($gtPos === false ? 0 : $gtPos) + 1) - 1;
                foreach ($this->extract($blk[1][0], $blockLang, $startLine) as $r) {
                    $push($r['endpoint'] !== '' ? $r['endpoint'] : $r['raw'], $r['kind'], $r['edgeType'], $r['line'], true, [
                        'method' => $r['method'],
                        'endpoint' => $r['endpoint'],
                    ]);
                }
            }
        }
    }

    private function extractCssRefs(string $text, callable $push): void
    {
        if (preg_match_all('/@(?:import|use|forward)\s+(?:url\(\s*)?[\'"]([^\'"]+)[\'"]\s*\)?/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'css-import', $m[0][1]);
            }
        }
        if (preg_match_all('/url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $push($m[1][0], 'path', 'css-asset', $m[0][1]);
            }
        }
    }

    private static function isIgnoredScheme(string $ref): bool
    {
        $r = trim($ref);
        return $r === '' || str_starts_with($r, '#') || preg_match('/^(?:mailto|tel|data|javascript):/i', $r) === 1;
    }

    private static function normalizeEndpoint(string $raw): string
    {
        $cleaned = PathUtils::cleanRef($raw);
        $cleaned = (string) preg_replace('/\$\{[^}]*\}/', '', $cleaned);
        $cleaned = (string) preg_replace('/<\?(?:php|=)?.*?\?>/is', '', $cleaned);
        $cleaned = (string) preg_replace('/\/+/', '/', $cleaned);
        $cleaned = (string) preg_replace('/\/$/', '', $cleaned);
        return trim($cleaned);
    }
}
