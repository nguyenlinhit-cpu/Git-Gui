<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\Dto\DiffFile;
use App\Git\Dto\DiffResult;
use App\Git\GitException;
use App\Git\GitRepository;

// Chức năng `git diff`: worktree, staged (--cached) hoặc giữa hai commit.
final class DiffCommand
{
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * @throws GitException
     */
    public function run(
        string $mode = 'worktree',
        ?string $from = null,
        ?string $to = null,
        ?string $path = null,
    ): DiffResult {
        $mode = strtolower($mode);
        if (!in_array($mode, ['worktree', 'staged', 'commits'], true)) {
            throw new GitException('Mode diff không hợp lệ. Chọn worktree, staged hoặc commits.');
        }

        $args = ['-c', 'core.quotePath=false', 'diff'];
        if ($mode === 'staged') {
            $args[] = '--cached';
        }
        $args = array_merge($args, [
            '--no-color',
            '--no-ext-diff',
            '--no-textconv',
            '--unified=3',
        ]);

        if ($mode === 'commits') {
            if ($from === null || $to === null) {
                throw new GitException('Diff commits cần cả from và to.');
            }
            $args[] = GitRepository::assertRevision($from, 'Revision from');
            $args[] = GitRepository::assertRevision($to, 'Revision to');
        }

        if ($path !== null) {
            $args[] = '--';
            $args[] = GitRepository::assertPath($path, 'Path diff');
        }

        return $this->parse($this->repository->runOrFail($args)->stdout);
    }

    private function parse(string $raw): DiffResult
    {
        $files = [];
        $current = null;

        foreach (explode("\n", $raw) as $line) {
            if (str_starts_with($line, 'diff --git ')) {
                $this->flush($current, $files);
                $fallback = '';
                if (preg_match('/^diff --git [^ ]+ (.+)$/', $line, $match) === 1) {
                    $fallback = $match[1];
                }
                $current = [
                    'fallback' => $fallback,
                    'old' => null,
                    'new' => null,
                    'additions' => 0,
                    'deletions' => 0,
                    'hunks' => [],
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (str_starts_with($line, '--- ')) {
                $current['old'] = self::stripPrefix($line);
                continue;
            }

            if (str_starts_with($line, '+++ ')) {
                $current['new'] = self::stripPrefix($line);
                continue;
            }

            if (preg_match('/^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/', $line, $match) === 1) {
                $current['hunks'][] = [
                    'header' => $line,
                    'oldStart' => (int) $match[1],
                    'oldLines' => isset($match[2]) && $match[2] !== '' ? (int) $match[2] : 1,
                    'newStart' => (int) $match[3],
                    'newLines' => isset($match[4]) && $match[4] !== '' ? (int) $match[4] : 1,
                ];
                continue;
            }

            if (str_starts_with($line, '+')) {
                $current['additions']++;
                continue;
            }

            if (str_starts_with($line, '-')) {
                $current['deletions']++;
            }
        }

        $this->flush($current, $files);

        return new DiffResult($raw, $files);
    }

    /**
     * @param array{fallback: string, old: string|null, new: string|null, additions: int, deletions: int, hunks: list<array{header: string, oldStart: int, oldLines: int, newStart: int, newLines: int}>}|null $current
     * @param list<DiffFile> $files
     */
    private function flush(?array &$current, array &$files): void
    {
        if ($current === null) {
            return;
        }

        $path = $current['new'] ?? $current['old'] ?? $current['fallback'];
        $files[] = new DiffFile(
            $path,
            $current['old'],
            $current['new'],
            $current['additions'],
            $current['deletions'],
            $current['hunks'],
        );
        $current = null;
    }

    private static function stripPrefix(string $line): ?string
    {
        $path = substr($line, 4);
        if ($path === '/dev/null') {
            return null;
        }

        return str_starts_with($path, 'a/') || str_starts_with($path, 'b/')
            ? substr($path, 2)
            : $path;
    }
}
