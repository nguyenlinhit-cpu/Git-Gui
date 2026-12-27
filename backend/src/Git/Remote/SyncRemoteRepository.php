<?php

declare(strict_types=1);

namespace App\Git\Remote;

use App\Git\GitException;
use App\Git\GitRepository;

// Đọc danh sách remote và thực hiện fetch / pull / push cho repository Git.
final class SyncRemoteRepository
{
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * @return array{branch: ?string, remotes: list<array{name: string, fetchUrl: string, pushUrl: string}>}
     */
    public function info(): array
    {
        $remoteResult = $this->repository->run(['remote', '-v']);
        $remotes = $remoteResult->isSuccess() ? self::parseRemotes($remoteResult->stdout) : [];

        $branchResult = $this->repository->run(['symbolic-ref', '--short', 'HEAD']);
        $branch = $branchResult->isSuccess() ? trim($branchResult->stdout) : null;
        if ($branch === '') {
            $branch = null;
        }

        return [
            'branch' => $branch,
            'remotes' => $remotes,
        ];
    }

    /**
     * @return array{action: string, remote: string, branch: ?string, output: string}
     * @throws GitException
     */
    public function sync(
        string $action,
        string $remote = 'origin',
        ?string $branch = null,
        bool $setUpstream = false,
    ): array {
        $action = strtolower(trim($action));
        if (!in_array($action, ['fetch', 'pull', 'push'], true)) {
            throw new GitException('Thao tác đồng bộ chỉ hỗ trợ fetch, pull hoặc push.');
        }

        $remote = trim($remote);
        if (preg_match('/^[A-Za-z0-9_.-]+$/', $remote) !== 1) {
            throw new GitException('Tên remote không hợp lệ.');
        }

        $branch = $branch !== null ? trim($branch) : null;
        if ($branch === '') {
            $branch = null;
        }
        if ($branch !== null && (
            str_starts_with($branch, '-')
            || str_contains($branch, '..')
            || preg_match('/^[A-Za-z0-9_.\/-]+$/', $branch) !== 1
        )) {
            throw new GitException('Tên nhánh không hợp lệ.');
        }

        $args = [$action];
        if ($action === 'push' && $setUpstream) {
            $args[] = '-u';
        }
        $args[] = $remote;
        if ($action !== 'fetch' && $branch !== null) {
            $args[] = $branch;
        }

        $result = $this->repository->run($args, 60);
        if (!$result->isSuccess()) {
            $err = trim($result->stderr !== '' ? $result->stderr : $result->stdout);
            throw new GitException(
                $err !== '' ? $err : "Lệnh git {$action} thất bại.",
                $result->exitCode,
                $result->stderr,
            );
        }

        return [
            'action' => $action,
            'remote' => $remote,
            'branch' => $branch,
            'output' => trim($result->stdout . "\n" . $result->stderr),
        ];
    }

    /**
     * @return list<array{name: string, fetchUrl: string, pushUrl: string}>
     */
    public static function parseRemotes(string $stdout): array
    {
        $map = [];
        foreach (preg_split('/\R/', trim($stdout)) ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            if (preg_match('/^([^\s]+)\s+([^\s]+)\s+\((fetch|push)\)$/', $line, $m) !== 1) {
                continue;
            }
            $name = $m[1];
            $url = $m[2];
            $type = $m[3];
            $map[$name] ??= ['name' => $name, 'fetchUrl' => '', 'pushUrl' => ''];
            if ($type === 'fetch') {
                $map[$name]['fetchUrl'] = $url;
            } else {
                $map[$name]['pushUrl'] = $url;
            }
        }

        return array_values($map);
    }
}
