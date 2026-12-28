<?php

declare(strict_types=1);

namespace App\GitHub\Repositories;

use App\Git\GitException;
use App\Git\GitRunner;
use App\GitHub\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\GitHubSessionStore;

/**
 * Clone một repository từ GitHub về thư mục được phép trên máy.
 */
final class CloneGitHubRepository
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;

    public function __construct(
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
        private readonly ?GitRunner $gitRunner = null,
    ) {
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
    }

    /**
     * @return array{repo: string, path: string, output: string}
     */
    public function run(string $repo, string $parentDir, ?string $folderName = null): array
    {
        $repo = self::assertRepoSlug($repo);

        if (!is_dir($parentDir)) {
            throw new GitHubException("Thư mục đích không tồn tại: {$parentDir}", 400);
        }

        $defaultFolder = explode('/', $repo, 2)[1];
        $folder = trim($folderName ?? '');
        if ($folder === '') {
            $folder = $defaultFolder;
        }
        if ($folder === '.' || $folder === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $folder) !== 1) {
            throw new GitHubException('Tên thư mục đích chỉ được chứa chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        }

        $targetPath = rtrim($parentDir, "\\/") . DIRECTORY_SEPARATOR . $folder;
        if (file_exists($targetPath)) {
            throw new GitHubException("Thư mục đã tồn tại: {$targetPath}", 409);
        }

        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Bạn cần đăng nhập GitHub trước khi clone repository.', 401);
        }

        if ($this->cli->isAvailable()) {
            $res = $this->cli->run(
                ['repo', 'clone', $repo, $folder],
                $parentDir,
                120,
                $token === 'gh-cli' ? null : $token,
            );
            if ($res['exitCode'] !== 0) {
                $err = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
                throw new GitHubException($err !== '' ? $err : "Không thể clone repository {$repo}.", 502);
            }

            return [
                'repo' => $repo,
                'path' => realpath($targetPath) ?: $targetPath,
                'output' => trim($res['stdout'] . "\n" . $res['stderr']),
            ];
        }

        if ($this->gitRunner === null) {
            throw new GitHubException('Máy chưa cài GitHub CLI (gh) và chưa có GitRunner dự phòng để clone.', 501);
        }

        try {
            $gitRes = $this->gitRunner->run(['clone', "https://github.com/{$repo}.git", $folder], $parentDir, 120);
        } catch (GitException $ex) {
            throw new GitHubException($ex->getMessage(), 502, $ex);
        }
        if (!$gitRes->isSuccess()) {
            $err = trim($gitRes->stderr !== '' ? $gitRes->stderr : $gitRes->stdout);
            throw new GitHubException($err !== '' ? $err : "Không thể clone repository {$repo}.", 502);
        }

        return [
            'repo' => $repo,
            'path' => realpath($targetPath) ?: $targetPath,
            'output' => trim($gitRes->stdout . "\n" . $gitRes->stderr),
        ];
    }

    public static function assertRepoSlug(string $repo): string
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
            throw new GitHubException('Tên repository phải có dạng owner/repo (vd. LoiHoRyan/Git-Gui).', 400);
        }

        return $repo;
    }
}
