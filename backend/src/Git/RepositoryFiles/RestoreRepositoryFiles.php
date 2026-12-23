<?php

declare(strict_types=1);

namespace App\Git\RepositoryFiles;

use App\Git\GitException;
use App\Git\GitRepository;

final class RestoreRepositoryFiles
{
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /** @return list<string> */
    public function listTrackedFiles(): array
    {
        $this->repository->requireRoot();

        return array_values(array_filter($this->trackedPaths(), static fn (string $path): bool => preg_match('//u', $path) === 1));
    }

    /** @param list<string> $files */
    public function run(string $scope, string $hash, ?string $file = null, array $files = []): void
    {
        $repo = $this->repository;
        $repo->requireRoot();
        $repo->requireCommit($hash);
        $paths = match ($scope) {
            'file' => [GitRepository::assertPath($file ?? '', 'Tệp')],
            'files' => array_values(array_unique($files)),
            'repo' => ['.'],
            default => throw new GitException('Phạm vi phải là một tệp, nhiều tệp hoặc toàn bộ repo.'),
        };
        if ($paths === []) {
            throw new GitException('Hãy chọn ít nhất một tệp để khôi phục.');
        }
        $tracked = array_flip($this->trackedPaths());
        if ($scope !== 'repo' && array_diff_key(array_flip($paths), $tracked) !== []) {
            throw new GitException('Hãy chọn tệp được Git theo dõi.');
        }
        $pathspec = $scope === 'files' ? [] : $paths;
        $status = $repo->runOrFail(['--literal-pathspecs', 'status', '--porcelain', '-z', '--no-renames', '--untracked-files=no', '--', ...$pathspec]);
        $selected = array_flip($paths);
        foreach (explode("\0", $status->stdout) as $entry) {
            if ($entry !== '' && ($scope !== 'files' || isset($selected[substr($entry, 3)]))) {
                throw new GitException('Hãy commit hoặc stash thay đổi trước khi khôi phục.');
            }
        }
        $tree = $repo->runOrFail(['--literal-pathspecs', 'ls-tree', '-rz', '--name-only', $hash, '--', ...$pathspec]);
        $targets = explode("\0", $tree->stdout);
        array_pop($targets);
        if ($scope !== 'repo') {
            $missing = array_diff($paths, $targets);
            if ($missing !== []) {
                throw new GitException('Tệp không tồn tại ở commit này: ' . reset($missing));
            }
            $targets = $paths;
        }
        // Git có thể ghi đè cả tệp bị ignore khi khôi phục một đường dẫn cũ.
        foreach ($targets as $target) {
            $full = $repo->path;
            $parts = explode('/', $target);
            foreach ($parts as $i => $part) {
                $full .= DIRECTORY_SEPARATOR . $part;
                if ($i === count($parts) - 1) {
                    if (!isset($tracked[$target]) && (file_exists($full) || is_link($full))) {
                        throw new GitException("Không thể ghi đè đường dẫn có sẵn: {$target}");
                    }
                } elseif (is_link($full) || (file_exists($full) && !is_dir($full))) {
                    throw new GitException("Đường dẫn bị chặn: {$target}");
                }
            }
        }
        $args = ['--literal-pathspecs', 'restore', "--source={$hash}", '--staged', '--worktree'];
        if ($scope !== 'files') {
            $repo->runOrFail([...$args, '--', ...$paths]);
            return;
        }

        // A folder selection can exceed the platform's command-line length limit.
        $pathspecFile = tempnam(sys_get_temp_dir(), 'git-gui-restore-');
        if ($pathspecFile === false) {
            throw new GitException('Không tạo được danh sách tệp tạm để khôi phục.');
        }
        try {
            $contents = implode("\0", $paths) . "\0";
            if (file_put_contents($pathspecFile, $contents) !== strlen($contents)) {
                throw new GitException('Không ghi được danh sách tệp cần khôi phục.');
            }
            $repo->runOrFail([...$args, "--pathspec-from-file={$pathspecFile}", '--pathspec-file-nul']);
        } finally {
            unlink($pathspecFile);
        }
    }

    /** @return list<string> */
    private function trackedPaths(): array
    {
        $paths = explode("\0", $this->repository->runOrFail(['ls-files', '-z', '--deduplicate'])->stdout);
        array_pop($paths);

        return $paths;
    }
}
