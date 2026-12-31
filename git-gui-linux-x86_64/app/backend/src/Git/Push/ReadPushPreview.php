<?php

declare(strict_types=1);

namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;

final class ReadPushPreview
{
    public function __construct(private readonly GitRepository $repository) {}

    public function run(string $url, string $remote, ?string $branch = null, bool $refresh = false, array $env = [], bool $selection = false): array
    {
        $repo = $this->repository;
        $repo->requireRoot();
        $source = $repo->runOrFail(['symbolic-ref', '--quiet', '--short', 'HEAD'])->stdout;
        $source = trim($source);
        $branch ??= $source;
        if (!$repo->run(['check-ref-format', 'refs/heads/' . $branch])->isSuccess()) {
            throw new GitException('Tên nhánh đích không hợp lệ.');
        }
        $head = trim($repo->runOrFail(['rev-parse', '--verify', 'HEAD'])->stdout);
        $target = '';
        if ($refresh) {
            $result = $repo->runner->run(['ls-remote', '--heads', $url, 'refs/heads/' . $branch], $repo->path, 60, $env);
            if (!$result->isSuccess()) throw new GitException('Không đọc được nhánh trên remote. Kiểm tra kết nối và quyền truy cập.', $result->exitCode, $result->stderr);
            if (trim($result->stdout) !== '') {
                // Concurrent previews must not overwrite each other's destination snapshot.
                $ref = 'refs/git-gui/push/' . bin2hex(random_bytes(12));
                try {
                    $result = $repo->runner->run(['fetch', '--no-tags', '--no-write-fetch-head', $url, '+refs/heads/' . $branch . ':' . $ref], $repo->path, 60, $env);
                    if (!$result->isSuccess()) throw new GitException('Không tải được trạng thái nhánh đích.', $result->exitCode, $result->stderr);
                    $target = trim($repo->runOrFail(['rev-parse', '--verify', $ref])->stdout);
                } finally {
                    $removed = $repo->run(['update-ref', '-d', $ref]);
                    if (!$removed->isSuccess()) error_log('Git GUI: không dọn được ref tạm của bản xem trước (git exit ' . $removed->exitCode . ').');
                }
            }
        } else {
            $result = $repo->run(['rev-parse', '--verify', 'refs/remotes/' . $remote . '/' . $branch]);
            if ($result->isSuccess()) $target = trim($result->stdout);
        }
        $range = $target === '' ? $head : $target . '..' . $head;
        if ($selection) {
            return ['source' => $source, 'branch' => $branch, 'head' => $head, 'target' => $target,
                'commits' => [], 'diverged' => false, 'fresh' => $refresh]
                + (new ReadSelectedFilesPreview($repo))->run($head, $target);
        }
        $raw = $repo->runOrFail(['log', '--format=%H%x00%B%x00', '-z', $range])->stdout;
        $parts = explode("\0", $raw);
        $commits = [];
        for ($i = 0; $i + 1 < count($parts); $i += 3) {
            if ($parts[$i] !== '') $commits[] = ['hash' => $parts[$i], 'message' => trim($parts[$i + 1])];
        }
        $files = $repo->runOrFail(['log', '--format=', '--name-only', '--no-renames', '-z', $range])->stdout;
        $paths = array_values(array_unique(array_filter(explode("\0", $files), static fn ($path) => $path !== '')));
        sort($paths);
        $diverged = false;
        if ($target !== '') {
            $ancestor = $repo->run(['merge-base', '--is-ancestor', $target, $head]);
            if ($ancestor->exitCode > 1) throw new GitException('Không kiểm tra được lịch sử nhánh đích.', $ancestor->exitCode, $ancestor->stderr);
            $diverged = !$ancestor->isSuccess();
        }
        return ['source' => $source, 'branch' => $branch, 'head' => $head, 'target' => $target,
            'commits' => $commits, 'files' => $paths, 'diverged' => $diverged,
            'canPush' => !$diverged && count($commits) > 0, 'fresh' => $refresh];
    }
}
