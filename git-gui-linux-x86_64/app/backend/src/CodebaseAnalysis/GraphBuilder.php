<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Mutable graph builder managing file/API/DB/folder nodes, dependency edges, and final stats.
final class GraphBuilder
{
    public readonly FolderRegistry $registry;

    /** @var array<string, array<string, mixed>> */
    public array $nodeMap = [];

    /** @var list<array<string, mixed>> */
    public array $edges = [];

    /** @var array<string, array<string, mixed>> */
    public array $dbTableMap = [];

    /** @var array<string, int> */
    private array $depEdgeIndex = [];

    private int $apiNodeCount = 0;

    public function __construct(string $rootName)
    {
        $this->registry = new FolderRegistry($rootName);
    }

    /**
     * @param array{path: string, content: string, size: int, isBinary: bool, lang: string} $f
     */
    public function addFileNode(array $f): void
    {
        $folderId = $this->registry->ensureFolder(PathUtils::dirname($f['path']));
        $fileId = 'file:' . $f['path'];
        $this->nodeMap[$fileId] = [
            'id' => $fileId,
            'kind' => 'file',
            'name' => PathUtils::basename($f['path']),
            'path' => $f['path'],
            'lang' => $f['lang'],
            'folderId' => $folderId,
            'depth' => $this->registry->getDepth($folderId) + 1,
            'size' => $f['size'],
            'isBinary' => $f['isBinary'],
            'content' => $f['content'],
            'lines' => $f['content'] !== '' ? substr_count($f['content'], "\n") + 1 : 0,
            'inDegree' => 0,
            'outDegree' => 0,
        ];
        $this->registry->addDirectFile($folderId, $fileId);
    }

    /**
     * @param array<string, mixed> $refObj
     */
    public function addDepRef(string $sourceId, string $targetId, array $refObj, bool $isApi = false): void
    {
        $key = "{$sourceId}->{$targetId}";
        if (!isset($this->depEdgeIndex[$key])) {
            $this->depEdgeIndex[$key] = count($this->edges);
            $this->edges[] = [
                'source' => $sourceId,
                'target' => $targetId,
                'kind' => 'dependency',
                'edgeType' => $refObj['edgeType'],
                'isApi' => $isApi,
                'refs' => [],
            ];
            if (isset($this->nodeMap[$sourceId])) {
                $this->nodeMap[$sourceId]['outDegree']++;
            }
            if (isset($this->nodeMap[$targetId])) {
                $this->nodeMap[$targetId]['inDegree']++;
            }
        } elseif ($isApi) {
            $idx = $this->depEdgeIndex[$key];
            $this->edges[$idx]['isApi'] = true;
            $this->edges[$idx]['edgeType'] = 'api-call';
        }

        $idx = $this->depEdgeIndex[$key];
        foreach ($this->edges[$idx]['refs'] as $existing) {
            if ($existing['line'] === $refObj['line'] && $existing['raw'] === $refObj['raw'] && $existing['method'] === $refObj['method']) {
                return;
            }
        }
        $this->edges[$idx]['refs'][] = $refObj;
    }

    public function ensureApiNode(string $endpoint, ?string $method): string
    {
        $cleanEp = trim($endpoint);
        [$host, $label, $isExternal] = self::parseApiEndpointLabel($cleanEp);
        $apiId = 'api:' . ($isExternal ? "{$host}:{$label}" : "route:{$label}");

        if (isset($this->nodeMap[$apiId])) {
            if ($method !== null && $method !== '' && !in_array($method, $this->nodeMap[$apiId]['methods'], true)) {
                $this->nodeMap[$apiId]['methods'][] = $method;
            }
            if (!in_array($cleanEp, $this->nodeMap[$apiId]['endpoints'], true)) {
                $this->nodeMap[$apiId]['endpoints'][] = $cleanEp;
            }
            return $apiId;
        }

        $folderId = $this->registry->ensureFolder($isExternal ? "external_api/{$host}" : 'api_endpoints');
        $this->nodeMap[$apiId] = [
            'id' => $apiId,
            'kind' => 'api',
            'name' => $label,
            'path' => $cleanEp,
            'host' => $host,
            'isExternal' => $isExternal,
            'methods' => ($method !== null && $method !== '') ? [$method] : [],
            'endpoints' => [$cleanEp],
            'lang' => 'api',
            'folderId' => $folderId,
            'depth' => $this->registry->getDepth($folderId) + 1,
            'size' => 0,
            'isBinary' => false,
            'content' => '',
            'lines' => 0,
            'inDegree' => 0,
            'outDegree' => 0,
        ];
        $this->apiNodeCount++;
        $this->registry->addDirectFile($folderId, $apiId);
        return $apiId;
    }

    /**
     * @param array<string, mixed> $opts
     */
    public function ensureDbTableNode(string $rawName, array $opts = []): ?string
    {
        $cleanName = SqlParserUtils::cleanSqlIdent($rawName);
        if ($cleanName === '') {
            return null;
        }
        $key = strtolower($cleanName);
        if (isset($this->dbTableMap[$key])) {
            if (!empty($opts['dialect']) && $this->dbTableMap[$key]['dialect'] === 'SQL') {
                $this->dbTableMap[$key]['dialect'] = (string) $opts['dialect'];
            }
            if (($opts['dbKind'] ?? '') === 'VIEW') {
                $this->dbTableMap[$key]['dbKind'] = 'VIEW';
            }
            if (!empty($opts['sqlFile']) && !in_array($opts['sqlFile'], $this->dbTableMap[$key]['sqlFiles'], true)) {
                $this->dbTableMap[$key]['sqlFiles'][] = (string) $opts['sqlFile'];
            }
            return $key;
        }

        $folderId = $this->registry->ensureFolder('database');
        $dbId = 'db:' . $key;
        $dbNode = [
            'id' => $dbId,
            'kind' => 'db',
            'name' => $cleanName,
            'path' => "database/{$cleanName}",
            'tableName' => $cleanName,
            'dbKind' => (string) ($opts['dbKind'] ?? 'TABLE'),
            'dialect' => (string) ($opts['dialect'] ?? 'SQL'),
            'columns' => [],
            'primaryKeys' => [],
            'foreignKeys' => [],
            'sqlFiles' => !empty($opts['sqlFile']) ? [(string) $opts['sqlFile']] : [],
            'lang' => 'db',
            'folderId' => $folderId,
            'depth' => $this->registry->getDepth($folderId) + 1,
            'size' => 0,
            'isBinary' => false,
            'content' => '',
            'lines' => 0,
            'inDegree' => 0,
            'outDegree' => 0,
        ];
        $this->dbTableMap[$key] = $dbNode;
        $this->nodeMap[$dbId] = $dbNode;
        $this->registry->addDirectFile($folderId, $dbId);
        return $key;
    }

    /**
     * @param list<array{path: string, content: string, size: int, isBinary: bool, lang: string}> $files
     * @return array<string, mixed>
     */
    public function finalize(string $rootName, array $files): array
    {
        foreach ($this->dbTableMap as $dbNode) {
            $id = (string) $dbNode['id'];
            if (isset($this->nodeMap[$id])) {
                $dbNode['inDegree'] = $this->nodeMap[$id]['inDegree'];
                $dbNode['outDegree'] = $this->nodeMap[$id]['outDegree'];
                $this->nodeMap[$id] = $dbNode;
            }
        }

        $this->registry->assignColors();
        $this->registry->aggregate();
        $folders = $this->registry->all();

        foreach ($folders as $folder) {
            $folderId = (string) $folder['id'];
            $this->nodeMap[$folderId] = [
                'id' => $folderId,
                'kind' => 'folder',
                'name' => $folder['name'],
                'path' => $folderId === '__root__' ? '/' : substr($folderId, 4),
                'lang' => 'folder',
                'folderId' => $folder['parentId'] ?? $folderId,
                'depth' => $folder['depth'],
                'totalFiles' => $folder['totalFiles'],
                'inDegree' => 0,
                'outDegree' => 0,
            ];
        }
        foreach ($folders as $folder) {
            if ($folder['parentId'] !== null) {
                $this->edges[] = ['source' => $folder['parentId'], 'target' => $folder['id'], 'kind' => 'hierarchy', 'edgeType' => 'folder-tree'];
            }
            foreach ($folder['directFileIds'] as $childId) {
                $this->edges[] = ['source' => $folder['id'], 'target' => $childId, 'kind' => 'contain', 'edgeType' => 'folder-file'];
            }
        }

        $dbCount = count($this->dbTableMap);
        $langCounts = ['php' => 0, 'js' => 0, 'html' => 0, 'css' => 0, 'sql' => 0, 'db' => $dbCount, 'api' => $this->apiNodeCount, 'other' => 0];
        foreach ($files as $f) {
            $langCounts[$f['lang']] = ($langCounts[$f['lang']] ?? 0) + 1;
        }

        $totalDeps = 0;
        $totalApiCalls = 0;
        $totalFks = 0;
        foreach ($this->edges as $e) {
            if ($e['kind'] !== 'dependency') {
                continue;
            }
            $totalDeps++;
            if (!empty($e['isApi'])) {
                $totalApiCalls++;
            }
            if ($e['edgeType'] === 'db-fk') {
                $totalFks++;
            }
        }

        return [
            'projectName' => $rootName,
            'rootFolderId' => $this->registry->rootFolderId,
            'folders' => $folders,
            'nodes' => array_values($this->nodeMap),
            'edges' => $this->edges,
            'normalizedFiles' => array_map(
                static fn (array $f): array => [
                    'path' => $f['path'],
                    'content' => $f['content'],
                    'size' => $f['size'],
                    'isBinary' => $f['isBinary'],
                ],
                $files,
            ),
            'stats' => [
                'totalFiles' => count($files),
                'totalApiNodes' => $this->apiNodeCount,
                'totalApiCalls' => $totalApiCalls,
                'totalDbTables' => $dbCount,
                'totalForeignKeys' => $totalFks,
                'totalFolders' => max(0, count($folders) - 1),
                'totalDependencies' => $totalDeps,
                'totalEdges' => count($this->edges),
                'langCounts' => $langCounts,
            ],
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: bool}
     */
    private static function parseApiEndpointLabel(string $cleanEp): array
    {
        $host = 'api-routes';
        $label = $cleanEp;
        $isExternal = false;

        if (PathUtils::isExternalUrl($cleanEp)) {
            $sanitized = (string) preg_replace('/\$\{[^}]*\}/', 'param', $cleanEp);
            $parsed = parse_url($sanitized);
            if (is_array($parsed) && isset($parsed['host'])) {
                $host = $parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
                $pathname = $parsed['path'] ?? '/';
                $label = ($pathname === '/' || $pathname === '') ? $host : $pathname;
                $isExternal = true;
            }
        } else {
            $parts = explode('?', $cleanEp, 2);
            $label = $parts[0] !== '' ? $parts[0] : $cleanEp;
        }

        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($label, 'UTF-8') > 36) {
                $label = mb_substr($label, 0, 33, 'UTF-8') . '…';
            }
        } elseif (strlen($label) > 36) {
            $label = substr($label, 0, 33) . '…';
        }

        return [$host, $label, $isExternal];
    }
}
