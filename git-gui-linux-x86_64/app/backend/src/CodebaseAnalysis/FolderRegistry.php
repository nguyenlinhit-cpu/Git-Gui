<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Manages the hierarchical folder registry, cluster palette colors, and recursive file counts.
final class FolderRegistry
{
    /** @var list<array{stroke: string, fill: string, label: string}> */
    private const CLUSTER_PALETTE = [
        ['stroke' => '#22d3ee', 'fill' => 'rgba(34, 211, 238, 0.08)', 'label' => '#38bdf8'],
        ['stroke' => '#94a3b8', 'fill' => 'rgba(148, 163, 184, 0.08)', 'label' => '#cbd5e1'],
        ['stroke' => '#f59e0b', 'fill' => 'rgba(245, 158, 11, 0.08)', 'label' => '#fbbf24'],
        ['stroke' => '#818cf8', 'fill' => 'rgba(129, 140, 248, 0.09)', 'label' => '#a5b4fc'],
        ['stroke' => '#10b981', 'fill' => 'rgba(16, 185, 129, 0.08)', 'label' => '#34d399'],
        ['stroke' => '#f472b6', 'fill' => 'rgba(244, 114, 182, 0.08)', 'label' => '#f9a8d4'],
        ['stroke' => '#60a5fa', 'fill' => 'rgba(96, 165, 250, 0.08)', 'label' => '#93c5fd'],
    ];

    /** @var array<string, array<string, mixed>> */
    private array $folders = [];

    public readonly string $rootFolderId;

    public function __construct(string $rootName)
    {
        $this->rootFolderId = '__root__';
        $this->makeFolder($this->rootFolderId, $rootName, null, 0);
    }

    public function ensureFolder(string $folderPath): string
    {
        if ($folderPath === '') {
            return $this->rootFolderId;
        }
        $id = 'dir:' . $folderPath;
        if (isset($this->folders[$id])) {
            return $id;
        }
        $parentId = $this->ensureFolder(PathUtils::dirname($folderPath));
        $parentDepth = (int) $this->folders[$parentId]['depth'];
        $this->makeFolder($id, PathUtils::basename($folderPath), $parentId, $parentDepth + 1);
        $this->folders[$parentId]['childFolderIds'][] = $id;
        return $id;
    }

    public function addDirectFile(string $folderId, string $nodeId): void
    {
        $this->folders[$folderId]['directFileIds'][] = $nodeId;
    }

    public function getDepth(string $folderId): int
    {
        return (int) $this->folders[$folderId]['depth'];
    }

    public function assignColors(): void
    {
        $branchIdx = 0;
        $paletteCount = count(self::CLUSTER_PALETTE);

        $visit = function (string $folderId, int $idx) use (&$visit, &$branchIdx, $paletteCount): void {
            $this->folders[$folderId]['colorIndex'] = $idx;
            $this->folders[$folderId]['color'] = self::CLUSTER_PALETTE[$idx % $paletteCount];
            $depth = (int) $this->folders[$folderId]['depth'];
            foreach ($this->folders[$folderId]['childFolderIds'] as $i => $cid) {
                $nextIdx = $depth === 0 ? $branchIdx++ : ($idx + $i + 1) % $paletteCount;
                $visit($cid, $nextIdx);
            }
        };

        $visit($this->rootFolderId, 1);
    }

    public function aggregate(): void
    {
        $visit = function (string $folderId) use (&$visit): array {
            $all = $this->folders[$folderId]['directFileIds'];
            foreach ($this->folders[$folderId]['childFolderIds'] as $cid) {
                array_push($all, ...$visit($cid));
            }
            $this->folders[$folderId]['allFileIds'] = $all;
            $this->folders[$folderId]['totalFiles'] = count($all);
            return $all;
        };

        $visit($this->rootFolderId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return array_values($this->folders);
    }

    private function makeFolder(string $id, string $name, ?string $parentId, int $depth): void
    {
        $this->folders[$id] = [
            'id' => $id,
            'name' => $name,
            'parentId' => $parentId,
            'depth' => $depth,
            'childFolderIds' => [],
            'directFileIds' => [],
            'allFileIds' => [],
            'totalFiles' => 0,
            'colorIndex' => 0,
            'color' => self::CLUSTER_PALETTE[0],
        ];
    }
}
