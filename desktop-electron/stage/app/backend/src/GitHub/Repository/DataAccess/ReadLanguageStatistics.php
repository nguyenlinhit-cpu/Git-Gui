<?php

declare(strict_types=1);

namespace App\GitHub\Repository\DataAccess;

use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryInput;

final class ReadLanguageStatistics
{
    private static ?array $languageCatalogCache = null;

    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    public function run(
        string $token,
        string $owner,
        string $repo,
        string $activeBranch,
        string $defaultBranch,
        ?string $commitSha = null,
    ): array {
        if ($activeBranch !== $defaultBranch) {
            $treeLangs = $this->fetchLanguagesFromTree($token, $owner, $repo, $commitSha ?? $activeBranch);
            if ($treeLangs !== null) {
                return $treeLangs;
            }
        }

        try {
            $raw = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}/languages");
        } catch (GitHubException) {
            return [];
        }
        if (array_is_list($raw) || $raw === []) {
            return [];
        }

        $clean = [];
        foreach ($raw as $lang => $bytes) {
            if (is_string($lang) && is_numeric($bytes) && (int) $bytes > 0) {
                $clean[$lang] = (int) $bytes;
            }
        }

        return self::formatLanguageStats($clean);
    }

    private function fetchLanguagesFromTree(string $token, string $owner, string $repo, string $treeRef): ?array
    {
        try {
            $data = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}/git/trees/" . RepositoryInput::encodeRepoPath($treeRef) . '?recursive=1');
        } catch (GitHubException) {
            return null;
        }
        $tree = $data['tree'] ?? null;
        if (!is_array($tree) || !array_is_list($tree)) {
            return null;
        }

        $bytesByLang = [];
        foreach ($tree as $node) {
            // Chỉ tính các nút kiểu 'blob' (tệp thật), bỏ qua 'tree' (thư mục) và 'commit' (submodule).
            if (!is_array($node) || ($node['type'] ?? null) !== 'blob') {
                continue;
            }
            $path = is_string($node['path'] ?? null) ? $node['path'] : '';
            $size = isset($node['size']) && is_numeric($node['size']) ? (int) $node['size'] : 0;
            if ($path === '' || $size <= 0 || self::isVendoredOrMinified($path)) {
                continue;
            }
            $lang = self::detectLanguageFromPath($path);
            if ($lang === null) {
                continue;
            }
            $bytesByLang[$lang] = ($bytesByLang[$lang] ?? 0) + $size;
        }

        return self::formatLanguageStats($bytesByLang);
    }

    private static function isVendoredOrMinified(string $path): bool
    {
        $lower = strtolower(str_replace('\\', '/', $path));
        if (str_ends_with($lower, '.min.js') || str_ends_with($lower, '.min.css')) {
            return true;
        }
        foreach (['vendor/', 'node_modules/', 'bower_components/', 'dist/', 'target/'] as $ignored) {
            if (str_starts_with($lower, $ignored) || str_contains($lower, '/' . $ignored)) {
                return true;
            }
        }

        return false;
    }

    private static function detectLanguageFromPath(string $path): ?string
    {
        $catalog = self::languageCatalog();
        $base = strtolower(basename($path));
        if ($base === '') {
            return null;
        }

        if (isset($catalog['filenames'][$base])) {
            return $catalog['filenames'][$base];
        }
        if (str_starts_with($base, 'dockerfile.')) {
            return 'Dockerfile';
        }
        if (str_starts_with($base, 'makefile.')) {
            return 'Makefile';
        }

        // Kiểm tra phần mở rộng kép trước (ví dụ: .blade.php, .zig.zon, .rs.in)
        $offset = strpos($base, '.');
        while ($offset !== false) {
            $suffix = substr($base, $offset + 1);
            if (str_contains($suffix, '.') && isset($catalog['compoundExtensions'][$suffix])) {
                return $catalog['compoundExtensions'][$suffix];
            }
            $offset = strpos($base, '.', $offset + 1);
        }

        $dot = strrpos($base, '.');
        if ($dot === false) {
            return null;
        }
        $ext = substr($base, $dot + 1);

        return $catalog['extensions'][$ext] ?? null;
    }

    private static function languageCatalog(): array
    {
        if (self::$languageCatalogCache !== null) {
            return self::$languageCatalogCache;
        }

        $empty = ['colors' => [], 'filenames' => [], 'compoundExtensions' => [], 'extensions' => []];
        $path = dirname(__DIR__) . '/github-languages.json';
        $raw = is_file($path) ? @file_get_contents($path) : false;
        if (!is_string($raw) || $raw === '') {
            return self::$languageCatalogCache = $empty;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::$languageCatalogCache = $empty;
        }

        self::$languageCatalogCache = [
            'colors' => is_array($decoded['colors'] ?? null) ? $decoded['colors'] : [],
            'filenames' => is_array($decoded['filenames'] ?? null) ? $decoded['filenames'] : [],
            'compoundExtensions' => is_array($decoded['compoundExtensions'] ?? null) ? $decoded['compoundExtensions'] : [],
            'extensions' => is_array($decoded['extensions'] ?? null) ? $decoded['extensions'] : [],
        ];

        return self::$languageCatalogCache;
    }

    private static function formatLanguageStats(array $bytesByLang): array
    {
        $total = array_sum($bytesByLang);
        if ($total <= 0) {
            return [];
        }
        arsort($bytesByLang);
        $colors = self::languageCatalog()['colors'];

        $list = [];
        foreach ($bytesByLang as $lang => $bytes) {
            $pct = round(($bytes / $total) * 100, 1);
            $list[] = [
                'name' => $lang,
                'bytes' => $bytes,
                'percent' => $pct > 0.0 ? $pct : 0.1,
                'color' => $colors[$lang] ?? null,
            ];
        }

        return $list;
    }
}
