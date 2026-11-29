<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\Dto\CommitResult;
use App\Git\GitException;
use App\Git\GitRepository;

// Chức năng `git commit` với message truyền qua argv (không qua shell).
final class CommitCommand
{
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * @throws GitException
     */
    public function run(
        string $message,
        bool $amend = false,
        bool $allowEmpty = false,
        bool $all = false,
    ): CommitResult {
        GitRepository::assertPath($message, 'Message commit');

        if (trim($message) === '') {
            throw new GitException('Message commit không được để trống.');
        }

        $args = ['commit', '-m', $message];
        if ($amend) {
            $args[] = '--amend';
        }
        if ($allowEmpty) {
            $args[] = '--allow-empty';
        }
        if ($all) {
            $args[] = '-a';
        }

        $result = $this->repository->runOrFail($args);
        $hash = trim($this->repository->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $shortHash = trim($this->repository->runOrFail(['rev-parse', '--short', 'HEAD'])->stdout);

        return new CommitResult($hash, $shortHash, trim($result->stdout));
    }
}
