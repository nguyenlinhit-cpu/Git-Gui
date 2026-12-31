<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Resolves classic <script> global JS function calls between scripts co-loaded by the same page.
final class LinkGlobalJsService
{
    /** @var array<string, true> */
    private const JS_BUILTINS = [
        'get' => true, 'set' => true, 'add' => true, 'has' => true, 'map' => true, 'for' => true,
        'log' => true, 'run' => true, 'pop' => true, 'min' => true, 'max' => true, 'abs' => true,
        'init' => true, 'open' => true, 'close' => true, 'load' => true, 'save' => true, 'send' => true,
        'find' => true, 'sort' => true, 'join' => true, 'push' => true, 'keys' => true,
        'alert' => true, 'confirm' => true, 'prompt' => true, 'print' => true, 'focus' => true,
        'blur' => true, 'click' => true, 'submit' => true, 'fetch' => true, 'parse' => true,
        'stringify' => true, 'eval' => true, 'Number' => true, 'String' => true, 'Boolean' => true,
        'Array' => true, 'Object' => true, 'Error' => true, 'Promise' => true, 'Date' => true,
        'Math' => true, 'JSON' => true, 'RegExp' => true, 'Map' => true, 'Set' => true,
        'URL' => true, 'FormData' => true, 'Worker' => true, 'setTimeout' => true, 'setInterval' => true,
        'clearTimeout' => true, 'clearInterval' => true, 'requestAnimationFrame' => true,
        'encodeURIComponent' => true, 'decodeURIComponent' => true, 'parseInt' => true,
        'parseFloat' => true, 'isNaN' => true, 'isFinite' => true,
    ];

    /**
     * @param list<array{path: string, content: string, lang?: string}> $files
     * @param list<array<string, mixed>> $edges
     * @param array<string, array<string, mixed>> $nodeMap
     * @param callable(string, string, array<string, mixed>, bool=): void $addDepRef
     */
    public function link(array $files, array $edges, array $nodeMap, callable $addDepRef): void
    {
        $fileContentById = [];
        foreach ($files as $f) {
            $fileContentById['file:' . $f['path']] = $f;
        }

        /** @var array<string, array<string, true>> $pagesWithScripts */
        $pagesWithScripts = [];
        foreach ($edges as $e) {
            if (($e['kind'] ?? '') !== 'dependency' || ($e['edgeType'] ?? '') !== 'html-link') {
                continue;
            }
            $targetId = (string) ($e['target'] ?? '');
            $tgt = $nodeMap[$targetId] ?? null;
            if ($tgt === null || ($tgt['lang'] ?? '') !== 'js') {
                continue;
            }
            $sourceId = (string) $e['source'];
            $pagesWithScripts[$sourceId][$targetId] = true;
        }

        foreach ($pagesWithScripts as $scriptSet) {
            if (count($scriptSet) < 2) {
                continue;
            }
            $group = array_keys($scriptSet);
            $uniqueSymbols = $this->collectUniqueTopLevelSymbols($group, $fileContentById);

            $hljsProvider = null;
            foreach ($group as $id) {
                if (preg_match('/highlight(?:\.min)?\.js$/i', $id) === 1) {
                    $hljsProvider = $id;
                    break;
                }
            }

            if ($uniqueSymbols === [] && $hljsProvider === null) {
                continue;
            }

            $symPattern = null;
            if ($uniqueSymbols !== []) {
                $escaped = array_map(
                    static fn (string $s): string => preg_quote($s, '/'),
                    array_keys($uniqueSymbols),
                );
                $symPattern = '/(?<![.\w$])(' . implode('|', $escaped) . ')\s*\(/';
            }

            foreach ($group as $fid) {
                $f = $fileContentById[$fid] ?? null;
                if ($f === null || ($f['content'] ?? '') === '' || preg_match('/\.min\.js$/i', $f['path']) === 1) {
                    continue;
                }
                $cleaned = (string) preg_replace_callback(
                    '/\'(?:\\\\.|[^\'\\\\\n])*\'|"(?:\\\\.|[^"\\\\\n])*"/',
                    static fn (array $m): string => str_repeat(' ', strlen($m[0])),
                    PathUtils::stripComments($f['content'], 'js'),
                );

                if ($symPattern !== null && preg_match_all($symPattern, $cleaned, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                    foreach ($matches as $m) {
                        $sym = $m[1][0];
                        $ownerId = $uniqueSymbols[$sym] ?? null;
                        if ($ownerId === null || $ownerId === $fid) {
                            continue;
                        }
                        $offset = $m[0][1];
                        $prefixStart = max(0, $offset - 16);
                        $prefix = substr($cleaned, $prefixStart, $offset - $prefixStart);
                        if (preg_match('/\bfunction\s*$/', $prefix) === 1) {
                            continue;
                        }
                        $addDepRef($fid, $ownerId, [
                            'line' => PathUtils::lineAt($cleaned, $offset),
                            'raw' => $sym,
                            'edgeType' => 'js-call',
                            'method' => null,
                            'endpoint' => "{$sym}()",
                        ]);
                    }
                }

                if ($hljsProvider !== null && $hljsProvider !== $fid) {
                    if (preg_match_all('/(?<![.\w$])hljs\s*\./', $cleaned, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                        foreach ($matches as $m) {
                            $addDepRef($fid, $hljsProvider, [
                                'line' => PathUtils::lineAt($cleaned, $m[0][1]),
                                'raw' => 'hljs',
                                'edgeType' => 'js-call',
                                'method' => null,
                                'endpoint' => 'hljs.*',
                            ]);
                        }
                    }
                }
            }
        }
    }

    /**
     * @param list<string> $group
     * @param array<string, array{path: string, content: string, lang?: string}> $fileContentById
     * @return array<string, string>
     */
    private function collectUniqueTopLevelSymbols(array $group, array $fileContentById): array
    {
        /** @var array<string, array<string, true>> $declOwners */
        $declOwners = [];
        $declPatterns = [
            '/^(?:async\s+)?function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/m',
            '/^(?:const|let|var)\s+([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(?:async\s*)?(?:\([^)]*\)\s*=>|[A-Za-z_][A-Za-z0-9_]*\s*=>|function\b)/m',
            '/^(?:window|globalThis)\.([A-Za-z_][A-Za-z0-9_]*)\s*=/m',
        ];

        foreach ($group as $fid) {
            $f = $fileContentById[$fid] ?? null;
            if ($f === null || ($f['content'] ?? '') === '' || preg_match('/\.min\.js$/i', $f['path']) === 1) {
                continue;
            }
            $stripped = PathUtils::stripComments($f['content'], 'js');
            foreach ($declPatterns as $pattern) {
                if (preg_match_all($pattern, $stripped, $matches)) {
                    foreach ($matches[1] as $sym) {
                        if (strlen($sym) < 3 || isset(self::JS_BUILTINS[$sym])) {
                            continue;
                        }
                        $declOwners[$sym][$fid] = true;
                    }
                }
            }
        }

        $unique = [];
        foreach ($declOwners as $sym => $owners) {
            if (count($owners) === 1) {
                $unique[$sym] = (string) array_key_first($owners);
            }
        }
        return $unique;
    }
}
