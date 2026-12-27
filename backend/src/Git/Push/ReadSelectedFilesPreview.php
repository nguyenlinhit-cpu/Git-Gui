<?php

declare(strict_types=1);
namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;

final class ReadSelectedFilesPreview
{
    public function __construct(private readonly GitRepository $repository) {}

    public function run(string $head, string $target): array
    {
        $repo = $this->repository;
        $empty = trim($repo->runOrFail(['mktree'])->stdout);
        $base = $empty;
        if ($target !== '') {
            $result = $repo->run(['merge-base', $head, $target]);
            if (!$result->isSuccess()) throw new GitException('Nhánh đích không có lịch sử chung hoặc thiếu lịch sử trên máy. Hãy đồng bộ repo trước.', $result->exitCode, $result->stderr);
            $base = trim($result->stdout);
        }
        $changed = $this->paths($base, $head);
        // shortcut: editing an already-published file again requires syncing local history first; track publish baselines if independent histories must be edited repeatedly.
        $different = $this->paths($target !== '' ? $target : $empty, $head);
        $files = array_values(array_intersect($changed, $different));
        $remoteChanges = $target !== '' ? $this->paths($base, $target) : [];
        return ['files' => $files, 'conflicts' => array_values(array_intersect($files, $remoteChanges)),
            'latestMessage' => trim($repo->runOrFail(['show', '-s', '--format=%B', $head])->stdout),
            'canPush' => count($files) > 0];
    }

    private function paths(string $from, string $to): array
    {
        $raw = $this->repository->runOrFail(['diff', '--name-only', '--no-renames', '-z', $from, $to, '--'])->stdout;
        return array_values(array_filter(explode("\0", $raw), static fn ($path) => $path !== ''));
    }
}
