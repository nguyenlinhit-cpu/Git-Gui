<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\GitException;
use App\Git\GitRepository;

// Chức năng `git add`: stage toàn repo, chỉ file đã theo dõi, hoặc một số path cụ thể.
final class AddCommand
{
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * @param list<string> $paths
     * @return array{ok: bool, mode: string, paths: list<string>, output: string}
     * @throws GitException
     */
    public function run(array $paths = [], bool $all = false, bool $update = false): array
    {
        foreach ($paths as $path) {
            if (!is_string($path)) {
                throw new GitException('Danh sách path add chỉ chứa chuỗi.');
            }
            GitRepository::assertPath($path, 'Path add');
        }
        /** @var list<string> $paths */
        $paths = array_values($paths);

        if ($all) {
            $mode = 'all';
            $args = ['add', '-A'];
        } elseif ($update) {
            $mode = 'update';
            $args = ['add', '-u'];
        } elseif ($paths !== []) {
            $mode = 'paths';
            $args = ['add'];
        } else {
            throw new GitException('Hãy truyền ít nhất một path, hoặc dùng all/update.');
        }

        // '--' giúp path bắt đầu bằng '-' không bị hiểu là option.
        if ($paths !== []) {
            $args[] = '--';
            foreach ($paths as $path) {
                $args[] = $path;
            }
        }

        $result = $this->repository->runOrFail($args);

        return [
            'ok' => true,
            'mode' => $mode,
            'paths' => $paths,
            'output' => trim($result->stdout),
        ];
    }
}
