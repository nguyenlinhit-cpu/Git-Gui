<?php

declare(strict_types=1);

namespace App\Git\RepositoryFiles;

use App\Git\GitException;
use App\Git\GitRepository;

final class BrowseRepositoryFiles
{
    public function __construct(private readonly GitRepository $repository)
    {
    }

    public function run(?string $file = null): array
    {
        $this->repository->requireRoot();
        $args = ['--literal-pathspecs', 'ls-files', '-z', '--cached', '--others', '--exclude-standard', '--deduplicate'];
        if ($file !== null) {
            $args[] = '--';
            $args[] = GitRepository::assertPath($file, 'Tệp');
        }
        $files = [];
        foreach (explode("\0", $this->repository->runOrFail($args)->stdout) as $path) {
            if ($path === '' || ($file !== null && $file !== $path) || !preg_match('//u', $path)) {
                continue;
            }
            $full = $this->repository->path . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (realpath($full) !== $full || !is_file($full)) {
                continue;
            }
            if ($file === null) {
                $files[] = $path;
                continue;
            }
            $code = @file_get_contents($full, false, null, 0, 524289);
            if ($code === false || strlen($code) > 524288 || str_contains($code, "\0") || !preg_match('//u', $code)) {
                throw new GitException('Chỉ đọc được tệp văn bản UTF-8 tối đa 512 KiB.');
            }

            return ['code' => $code];
        }
        if ($file !== null) {
            throw new GitException('Tệp không có trong Explorer.');
        }

        return ['files' => $files];
    }
}
