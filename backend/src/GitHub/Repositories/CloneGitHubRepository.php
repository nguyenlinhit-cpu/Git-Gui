<?php

declare(strict_types=1);

namespace App\GitHub\Repositories;

use App\GitHub\GhException;
use App\GitHub\GhRunner;

// Clone một repository từ GitHub về thư mục trên máy bằng `gh repo clone`.
final class CloneGitHubRepository
{
    public function __construct(private readonly GhRunner $runner)
    {
    }

    /**
     * @return array{repo: string, path: string, output: string}
     * @throws GhException
     */
    public function run(string $repo, string $parentDir, ?string $folderName = null): array
    {
        $repo = trim($repo);
        $parts = explode('/', $repo);
        if (
            count($parts) !== 2
            || preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo) !== 1
            || in_array('.', $parts, true)
            || in_array('..', $parts, true)
            || str_starts_with($parts[0], '-')
            || str_starts_with($parts[1], '-')
        ) {
            throw new GhException('Tên repository phải có dạng owner/repo (vd. LoiHoRyan/Git-Gui).');
        }

        if (!is_dir($parentDir)) {
            throw new GhException("Thư mục đích không tồn tại: {$parentDir}");
        }

        $defaultFolder = explode('/', $repo, 2)[1];
        $folder = trim($folderName ?? '');
        if ($folder === '') {
            $folder = $defaultFolder;
        }

        if ($folder === '.' || $folder === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $folder) !== 1) {
            throw new GhException('Tên thư mục đích chỉ được chứa chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
        }

        $targetPath = rtrim($parentDir, "\\/") . DIRECTORY_SEPARATOR . $folder;
        if (file_exists($targetPath)) {
            throw new GhException("Thư mục đã tồn tại: {$targetPath}");
        }

        $result = $this->runner->run(['repo', 'clone', $repo, $folder], $parentDir, 120);
        if (!$result->isSuccess()) {
            $err = trim($result->stderr !== '' ? $result->stderr : $result->stdout);
            throw new GhException(
                $err !== '' ? $err : "Không thể clone repository {$repo}.",
                $result->exitCode,
                $result->stderr,
            );
        }

        return [
            'repo' => $repo,
            'path' => realpath($targetPath) ?: $targetPath,
            'output' => trim($result->stdout . "\n" . $result->stderr),
        ];
    }
}
