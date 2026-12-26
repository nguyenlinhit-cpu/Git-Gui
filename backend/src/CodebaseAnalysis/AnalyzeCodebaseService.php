<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Orchestrates full codebase analysis into a JSON-serializable hierarchical cluster graph.
final class AnalyzeCodebaseService
{
    private readonly ExtractReferencesService $extractReferences;
    private readonly LinkGlobalJsService $linkGlobalJs;
    private readonly ParseSqlSchemaService $parseSqlSchema;
    private readonly LinkSqlQueriesService $linkSqlQueries;

    public function __construct(
        ?ExtractReferencesService $extractReferences = null,
        ?LinkGlobalJsService $linkGlobalJs = null,
        ?ParseSqlSchemaService $parseSqlSchema = null,
        ?LinkSqlQueriesService $linkSqlQueries = null,
    ) {
        $this->extractReferences = $extractReferences ?? new ExtractReferencesService();
        $this->linkGlobalJs = $linkGlobalJs ?? new LinkGlobalJsService();
        $this->parseSqlSchema = $parseSqlSchema ?? new ParseSqlSchemaService();
        $this->linkSqlQueries = $linkSqlQueries ?? new LinkSqlQueriesService();
    }

    /**
     * @param list<array<string, mixed>> $rawFiles
     * @param list<string> $extraFolders
     * @return array<string, mixed>
     */
    public function analyze(array $rawFiles, string $projectName = 'project', array $extraFolders = []): array
    {
        [$files, $rootName, $cleanedExtra] = $this->normalizeInputs($rawFiles, $projectName, $extraFolders);
        $graph = new GraphBuilder($rootName);

        foreach ($cleanedExtra as $dir) {
            if (!PathUtils::isIgnoredPath($dir)) {
                $graph->registry->ensureFolder($dir);
            }
        }
        foreach ($files as $f) {
            $graph->addFileNode($f);
        }

        $addDepRef = $graph->addDepRef(...);
        $ensureDbTableNode = $graph->ensureDbTableNode(...);

        // 1. Code, API & Route dependency resolution
        $this->resolveCodeDependencies($files, $graph);

        // 2. Classic <script> JS global calls & MySQL/PostgreSQL schema + SQL queries
        $this->linkGlobalJs->link($files, $graph->edges, $graph->nodeMap, $addDepRef);
        $this->parseSqlSchema->parse($files, $graph->dbTableMap, $ensureDbTableNode, $addDepRef);
        $this->linkSqlQueries->link($files, $graph->dbTableMap, $ensureDbTableNode, $addDepRef);

        // 3. Finalize folder colors, counts, hubs & structural spine edges
        return $graph->finalize($rootName, $files);
    }

    /**
     * @param list<array<string, mixed>> $rawFiles
     * @param list<string> $extraFolders
     * @return array{0: list<array{path: string, content: string, size: int, isBinary: bool, lang: string}>, 1: string, 2: list<string>}
     */
    private function normalizeInputs(array $rawFiles, string $projectName, array $extraFolders): array
    {
        $files = [];
        foreach ($rawFiles as $f) {
            $p = PathUtils::normalizePath(isset($f['path']) ? (string) $f['path'] : '');
            if ($p === '' || PathUtils::isIgnoredPath($p)) {
                continue;
            }
            $binary = array_key_exists('isBinary', $f) && $f['isBinary'] !== null
                ? (bool) $f['isBinary']
                : PathUtils::isBinaryFile($p);
            $content = !$binary && isset($f['content']) && is_string($f['content']) ? $f['content'] : '';
            $size = array_key_exists('size', $f) && $f['size'] !== null ? (int) $f['size'] : strlen($content);
            $files[] = [
                'path' => $p,
                'content' => $content,
                'size' => $size,
                'isBinary' => $binary,
                'lang' => PathUtils::detectLanguage($p),
            ];
        }

        $cleanedExtra = [];
        foreach ($extraFolders as $d) {
            $norm = PathUtils::normalizePath((string) $d);
            if ($norm !== '') {
                $cleanedExtra[] = $norm;
            }
        }

        $rootName = $projectName;
        if ($files !== [] && $cleanedExtra === []) {
            $firstSeg = explode('/', $files[0]['path'], 2)[0];
            $allShareRoot = true;
            foreach ($files as $f) {
                if (!str_contains($f['path'], '/') || explode('/', $f['path'], 2)[0] !== $firstSeg) {
                    $allShareRoot = false;
                    break;
                }
            }
            if ($allShareRoot) {
                $rootName = $firstSeg;
                $prefixLen = strlen($firstSeg) + 1;
                foreach ($files as $i => $f) {
                    $files[$i]['path'] = substr($f['path'], $prefixLen);
                }
            }
        }

        return [$files, $rootName, $cleanedExtra];
    }

    /**
     * @param list<array{path: string, content: string, size: int, isBinary: bool, lang: string}> $files
     */
    private function resolveCodeDependencies(array $files, GraphBuilder $graph): void
    {
        $resolver = new ResolveReferenceService($files);
        foreach ($files as $f) {
            if ($f['isBinary'] || $f['content'] === '') {
                continue;
            }
            $sourceId = 'file:' . $f['path'];
            foreach ($this->extractReferences->extract($f['content'], $f['lang']) as $ref) {
                $targetId = null;
                if ($ref['kind'] === 'api') {
                    if (!PathUtils::isExternalUrl($ref['endpoint'])) {
                        $routeHit = $resolver->resolve($f['path'], ['kind' => 'route', 'raw' => $ref['raw']]);
                        if (is_array($routeHit) && $routeHit['path'] !== $f['path']) {
                            $targetId = 'file:' . $routeHit['path'];
                            if ($routeHit['handler'] !== null && $routeHit['handler'] !== '') {
                                $baseEp = $ref['endpoint'] !== '' ? $ref['endpoint'] : $ref['raw'];
                                $ref['endpoint'] = "{$baseEp} → {$routeHit['handler']}()";
                            }
                        }
                        if ($targetId === null) {
                            $resolved = $resolver->resolve($f['path'], ['kind' => 'path', 'raw' => $ref['raw']]);
                            if (is_string($resolved) && $resolved !== $f['path']) {
                                $targetId = 'file:' . $resolved;
                            }
                        }
                    }
                    if ($targetId === null) {
                        $ep = $ref['endpoint'] !== '' ? $ref['endpoint'] : $ref['raw'];
                        if ($ep === '' || (!PathUtils::isExternalUrl($ep) && !str_contains($ep, '/') && !str_contains($ep, '.'))) {
                            continue;
                        }
                        $targetId = $graph->ensureApiNode($ep, $ref['method']);
                    }
                } else {
                    $targetPath = $resolver->resolve($f['path'], $ref);
                    if (!is_string($targetPath) || $targetPath === $f['path']) {
                        continue;
                    }
                    $targetId = 'file:' . $targetPath;
                }

                if ($targetId === '' || $targetId === $sourceId) {
                    continue;
                }

                $isApi = $ref['kind'] === 'api' || $ref['edgeType'] === 'api-call' || $ref['edgeType'] === 'html-form';
                $graph->addDepRef($sourceId, $targetId, [
                    'line' => $ref['line'],
                    'raw' => $ref['raw'],
                    'edgeType' => $ref['edgeType'],
                    'method' => $ref['method'],
                    'endpoint' => $ref['endpoint'] !== '' ? $ref['endpoint'] : $ref['raw'],
                ], $isApi);
            }
        }
    }
}
