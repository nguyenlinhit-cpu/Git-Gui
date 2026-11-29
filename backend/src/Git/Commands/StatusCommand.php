<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\Dto\StatusEntry;
use App\Git\Dto\StatusResult;
use App\Git\GitRepository;

// Chức năng `git status`: trả về branch, upstream và các file thay đổi.
final class StatusCommand
{
    public function __construct(private readonly GitRepository $repository)
    {
    }

    public function run(): StatusResult
    {
        $raw = $this->repository->runOrFail([
            'status',
            '--porcelain=v1',
            '-z',
            '--branch',
            '--untracked-files=all',
        ])->stdout;

        return $this->parse($raw);
    }

    private function parse(string $raw): StatusResult
    {
        $tokens = explode("\0", $raw);
        if ($tokens !== [] && end($tokens) === '') {
            array_pop($tokens);
        }

        $branch = null;
        $upstream = null;
        $ahead = 0;
        $behind = 0;
        $entries = [];

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (str_starts_with($token, '## ')) {
                $branchInfo = substr($token, 3);
                if (preg_match('/^(.+?)(?: \.\.\. ([^\s\[]+))?(?: \[([^\]]*)\])?$/', $branchInfo, $match) === 1) {
                    $branch = $match[1];
                    $upstream = isset($match[2]) && $match[2] !== '' ? $match[2] : null;
                    $tracking = $match[3] ?? '';
                    if (preg_match('/ahead (\d+)/', $tracking, $m) === 1) {
                        $ahead = (int) $m[1];
                    }
                    if (preg_match('/behind (\d+)/', $tracking, $m) === 1) {
                        $behind = (int) $m[1];
                    }
                }

                continue;
            }

            if (strlen($token) < 4) {
                continue;
            }

            $index = $token[0];
            $worktree = $token[1];
            $path = substr($token, 3);
            $oldPath = null;

            // Với rename/copy, output -z là: XY path-mới\0path-cũ\0.
            if (in_array($index, ['R', 'C'], true) || in_array($worktree, ['R', 'C'], true)) {
                if ($i + 1 < $count) {
                    $oldPath = $tokens[++$i];
                }
            }

            $entries[] = new StatusEntry($index, $worktree, $path, $oldPath);
        }

        return new StatusResult($branch, $upstream, $ahead, $behind, $entries);
    }
}
