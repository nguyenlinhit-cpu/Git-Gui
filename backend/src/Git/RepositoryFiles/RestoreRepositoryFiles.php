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

    public function run(string $scope, string $hash, ?string $file = null): void
    {
        $repo = $this->repository;
        $repo->requireRoot();
        $repo->requireCommit($hash);
        $path = match ($scope) {
            'file' => GitRepository::assertPath($file ?? '', 'Tệp'),
            'repo' => '.',
            default => throw new GitException('Scope phải là file hoặc repo.'),
        };
        $tracked = array_flip(explode("\0", $repo->runOrFail(['ls-files', '-z'])->stdout));
        if ($scope === 'file' && !isset($tracked[$path])) {
            throw new GitException('Hãy chọn tệp được Git theo dõi.');
        }
        $status = $repo->runOrFail(['--literal-pathspecs', 'status', '--porcelain', '-z', '--untracked-files=no', '--', $path]);
        if ($status->stdout !== '') {
            throw new GitException('Hãy commit hoặc stash thay đổi trước khi khôi phục.');
        }
        $tree = $repo->runOrFail(['--literal-pathspecs', 'ls-tree', '-rz', '--name-only', $hash, '--', $path]);
        $targets = explode("\0", $tree->stdout);
        array_pop($targets);
        if ($scope === 'file' && $targets !== [$path]) {
            throw new GitException('Tệp không tồn tại ở commit này.');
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
        $repo->runOrFail(['--literal-pathspecs', 'restore', "--source={$hash}", '--staged', '--worktree', '--', $path]);
    }
}
