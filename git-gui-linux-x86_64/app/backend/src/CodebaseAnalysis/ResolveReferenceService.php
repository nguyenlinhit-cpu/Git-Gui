<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Resolves file paths, PHP PSR-4 symbols, and PHP API routes to project files.
final class ResolveReferenceService
{
    private const PATH_EXTENSIONS = ['.js', '.ts', '.jsx', '.tsx', '.mjs', '.php', '.css', '.scss', '.html', '.json'];
    private const PARTIAL_EXTENSIONS = ['', '.scss', '.sass', '.css'];
    private const INDEX_FILES = ['index.js', 'index.ts', 'index.php', 'index.html', 'index.css'];
    private const COMMON_PREFIXES = ['public', 'src', 'app', 'web', 'www', 'assets'];

    /** @var array<string, true> */
    private array $pathSet = [];

    /** @var array<string, string> */
    private array $lowerPathMap = [];

    /** @var array<string, list<string>> */
    private array $byBasename = [];

    /** @var array<string, string> */
    private array $byPhpFqcn = [];

    /** @var array<string, list<string>> */
    private array $byPhpClass = [];

    /** @var array<string, array{path: string, handler: ?string}> */
    private array $byPhpRoute = [];

    /**
     * @param list<array{path: string, lang?: string, content?: string}> $files
     */
    public function __construct(array $files)
    {
        foreach ($files as $f) {
            $path = (string) ($f['path'] ?? '');
            if ($path === '') {
                continue;
            }
            $this->pathSet[$path] = true;
            $this->lowerPathMap[strtolower($path)] = $path;

            $base = strtolower(PathUtils::basename($path));
            $this->byBasename[$base][] = $path;

            $content = (string) ($f['content'] ?? '');
            if (($f['lang'] ?? '') === 'php' && $content !== '') {
                $this->indexPhpFile($path, $content);
            }
        }
    }

    /**
     * @param array{kind: string, raw: string} $ref
     * @return array{path: string, handler: ?string}|string|null
     */
    public function resolve(string $sourcePath, array $ref): array|string|null
    {
        $kind = $ref['kind'];
        $raw = $ref['raw'];

        if ($kind === 'route') {
            $key = rtrim(strtolower($raw), '/');
            return $this->byPhpRoute[$key] ?? null;
        }

        if ($kind === 'symbol') {
            return $this->resolvePhpSymbol($sourcePath, $raw);
        }

        $srcDir = PathUtils::dirname($sourcePath);
        if (!str_starts_with($raw, '/')) {
            $rel = $this->tryCandidates($srcDir !== '' ? "{$srcDir}/{$raw}" : $raw);
            if ($rel !== null) {
                return $rel;
            }
        }

        $trimmedRoot = ltrim($raw, '/');
        $fromRoot = $this->tryCandidates($trimmedRoot);
        if ($fromRoot !== null) {
            return $fromRoot;
        }

        foreach (self::COMMON_PREFIXES as $prefix) {
            $prefixed = $this->tryCandidates("{$prefix}/{$trimmedRoot}");
            if ($prefixed !== null) {
                return $prefixed;
            }
        }

        $normRaw = strtolower(PathUtils::normalizePath($raw));
        if ($normRaw !== '') {
            $suffix = '/' . $normRaw;
            foreach ($this->pathSet as $p => $_) {
                if (str_ends_with(strtolower($p), $suffix)) {
                    return $p;
                }
            }
            $bMatches = $this->byBasename[PathUtils::basename($normRaw)] ?? [];
            if (count($bMatches) === 1) {
                return $bMatches[0];
            }
        }

        return null;
    }

    private function indexPhpFile(string $path, string $content): void
    {
        $namespace = preg_match('/^\s*namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', $content, $nsMatch)
            ? $nsMatch[1]
            : '';

        if (preg_match_all('/\b(?:class|interface|trait|enum)\s+([A-Za-z_][A-Za-z0-9_]*)/', $content, $classMatches)) {
            foreach ($classMatches[1] as $cls) {
                $fqcn = strtolower($namespace !== '' ? "{$namespace}\\{$cls}" : $cls);
                $this->byPhpFqcn[$fqcn] = $path;
                $clsLower = strtolower($cls);
                $this->byPhpClass[$clsLower][] = $path;
            }
        }

        $stem = strtolower((string) preg_replace('/\.php$/i', '', PathUtils::basename($path)));
        if (!isset($this->byPhpClass[$stem]) || !in_array($path, $this->byPhpClass[$stem], true)) {
            $this->byPhpClass[$stem][] = $path;
        }

        // PHP route definitions: '/api/status' => 'status' or case '/api/status':
        if (preg_match_all('/[\'"](\/api\/[A-Za-z0-9_\/-]+)[\'"]\s*=>\s*[\'"]([A-Za-z0-9_@:\\\\-]+)[\'"]/', $content, $routeMatches, PREG_SET_ORDER)) {
            foreach ($routeMatches as $m) {
                $routeKey = rtrim(strtolower($m[1]), '/');
                if (!isset($this->byPhpRoute[$routeKey])) {
                    $this->byPhpRoute[$routeKey] = ['path' => $path, 'handler' => $m[2]];
                }
            }
        }
        if (preg_match_all('/(?:case|===|==)\s*[\'"](\/api\/[A-Za-z0-9_\/-]+)[\'"]/', $content, $caseMatches, PREG_SET_ORDER)) {
            foreach ($caseMatches as $m) {
                $routeKey = rtrim(strtolower($m[1]), '/');
                if (!isset($this->byPhpRoute[$routeKey])) {
                    $this->byPhpRoute[$routeKey] = ['path' => $path, 'handler' => null];
                }
            }
        }
    }

    private function resolvePhpSymbol(string $sourcePath, string $raw): ?string
    {
        $normSym = ltrim($raw, '\\');
        $lowerSym = strtolower($normSym);
        if (isset($this->byPhpFqcn[$lowerSym])) {
            return $this->byPhpFqcn[$lowerSym];
        }

        $lowerSlash = strtolower(str_replace('\\', '/', $normSym) . '.php');
        foreach ($this->pathSet as $p => $_) {
            $lowerP = strtolower($p);
            if ($lowerP === $lowerSlash || str_ends_with($lowerP, '/' . $lowerSlash)) {
                return $p;
            }
        }

        $parts = explode('\\', $normSym);
        $shortName = strtolower(end($parts) ?: '');
        $matches = $this->byPhpClass[$shortName] ?? [];
        if (count($matches) === 1) {
            return $matches[0];
        }
        if (count($matches) > 1) {
            $srcDir = PathUtils::dirname($sourcePath);
            foreach ($matches as $m) {
                if (PathUtils::dirname($m) === $srcDir) {
                    return $m;
                }
            }
            $srcTop = explode('/', $sourcePath, 2)[0];
            foreach ($matches as $m) {
                if (explode('/', $m, 2)[0] === $srcTop) {
                    return $m;
                }
            }
            return $matches[0];
        }

        return null;
    }

    private function tryCandidates(string $basePath): ?string
    {
        $clean = PathUtils::normalizePath($basePath);
        if ($clean === '') {
            return null;
        }
        if (isset($this->pathSet[$clean])) {
            return $clean;
        }
        $lowerClean = strtolower($clean);
        if (isset($this->lowerPathMap[$lowerClean])) {
            return $this->lowerPathMap[$lowerClean];
        }

        foreach (self::PATH_EXTENSIONS as $ext) {
            $cand = $clean . $ext;
            if (isset($this->pathSet[$cand])) {
                return $cand;
            }
            $lowerCand = strtolower($cand);
            if (isset($this->lowerPathMap[$lowerCand])) {
                return $this->lowerPathMap[$lowerCand];
            }
        }

        $dir = PathUtils::dirname($clean);
        $base = PathUtils::basename($clean);
        foreach (self::PARTIAL_EXTENSIONS as $ext) {
            $partial = PathUtils::normalizePath(($dir !== '' ? $dir . '/' : '') . '_' . $base . $ext);
            if (isset($this->pathSet[$partial])) {
                return $partial;
            }
        }

        foreach (self::INDEX_FILES as $idx) {
            $cand = PathUtils::normalizePath("{$clean}/{$idx}");
            if (isset($this->pathSet[$cand])) {
                return $cand;
            }
        }

        return null;
    }
}
