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
        $hasCommonHistory = false;
        if ($target !== '') {
            $result = $repo->run(['merge-base', $head, $target]);
            if ($result->isSuccess()) {
                $base = trim($result->stdout);
                $hasCommonHistory = true;
            } elseif ($result->exitCode !== 1) {
                throw new GitException('Không kiểm tra được lịch sử nhánh đích.', $result->exitCode, $result->stderr);
            }
        }
        $changed = $this->paths($empty, $head);
        if ($hasCommonHistory) $changed = array_unique([...$changed, ...$this->paths($base, $head)]);
        $different = $this->paths($target !== '' ? $target : $empty, $head);
        $files = array_values(array_intersect($changed, $different));
        sort($files);
        // Selecting a path explicitly publishes the source version; the target tip is rechecked before sending.
        return ['files' => $files, 'conflicts' => [],
            'latestMessage' => trim($repo->runOrFail(['show', '-s', '--format=%B', $head])->stdout),
            'canPush' => count($files) > 0];
    }

    private function paths(string $from, string $to): array
    {
        $raw = $this->repository->runOrFail(['diff', '--name-only', '--no-renames', '-z', $from, $to, '--'])->stdout;
        return array_values(array_filter(explode("\0", $raw), static fn ($path) => $path !== ''));
    }
}
