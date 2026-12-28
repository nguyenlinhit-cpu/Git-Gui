<?php

declare(strict_types=1);

namespace App\GitHub\Repositories;

use App\Git\GitException;
use App\Git\GitRepository;
use App\GitHub\GitHubApiClient;
use App\GitHub\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\GitHubSessionStore;

/**
 * Tạo repository mới trên GitHub từ repo Git local hiện tại (`gh repo create` hoặc REST API).
 */
final class PublishGitHubRepository
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;
    private readonly GitHubApiClient $api;

    public function __construct(
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
        ?GitHubApiClient $api = null,
    ) {
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
        $this->api = $api ?? new GitHubApiClient();
    }

    /**
     * @return array{name: string, visibility: string, url: ?string, output: string}
     */
    public function run(GitRepository $repository, string $name, string $visibility = 'private', bool $push = true): array
    {
        $name = self::assertRepoName($name);
        $vis = strtolower(trim($visibility));
        if (!in_array($vis, ['public', 'private'], true)) {
            throw new GitHubException('Chế độ hiển thị chỉ hỗ trợ public hoặc private.', 400);
        }

        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Bạn cần đăng nhập GitHub trước khi tạo repository.', 401);
        }

        if ($this->cli->isAvailable()) {
            $args = ['repo', 'create', $name, '--source=.', '--remote=origin', '--' . $vis];
            if ($push) {
                $args[] = '--push';
            }
            $res = $this->cli->run($args, $repository->path, 60, $token === 'gh-cli' ? null : $token);
            if ($res['exitCode'] !== 0) {
                $err = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
                throw new GitHubException($err !== '' ? $err : "Không tạo được repository {$name} trên GitHub.", 502);
            }

            $output = trim($res['stdout'] . "\n" . $res['stderr']);
            $url = preg_match('#https://github\.com/\S+#', $output, $m) === 1 ? $m[0] : null;

            return [
                'name' => $name,
                'visibility' => $vis,
                'url' => $url,
                'output' => $output,
            ];
        }

        if ($token === 'gh-cli') {
            throw new GitHubException('Không tìm thấy GitHub CLI (gh) để thực hiện tạo repository.', 501);
        }

        $repoOnly = str_contains($name, '/') ? explode('/', $name, 2)[1] : $name;
        $created = $this->api->requestJson('POST', '/user/repos', $token, [
            'name' => $repoOnly,
            'private' => $vis === 'private',
        ]);
        $cloneUrl = is_string($created['clone_url'] ?? null) ? $created['clone_url'] : null;
        $htmlUrl = is_string($created['html_url'] ?? null) ? $created['html_url'] : null;

        if ($cloneUrl !== null) {
            try {
                $repository->runOrFail(['remote', 'add', 'origin', $cloneUrl]);
                if ($push) {
                    $branchRes = $repository->run(['symbolic-ref', '--short', 'HEAD']);
                    $branch = $branchRes->isSuccess() && trim($branchRes->stdout) !== '' ? trim($branchRes->stdout) : 'main';
                    $repository->runOrFail(['push', '-u', 'origin', $branch], 60);
                }
            } catch (GitException $ex) {
                throw new GitHubException($ex->getMessage(), 502, $ex);
            }
        }

        return [
            'name' => is_string($created['full_name'] ?? null) ? $created['full_name'] : $name,
            'visibility' => $vis,
            'url' => $htmlUrl,
            'output' => $htmlUrl !== null ? "Đã tạo {$htmlUrl}" : "Đã tạo {$name}",
        ];
    }

    public static function assertRepoName(string $name): string
    {
        $name = trim($name);
        $parts = explode('/', $name);
        $hasInvalidPart = in_array('', $parts, true)
            || in_array('.', $parts, true)
            || in_array('..', $parts, true);
        if (
            $name === ''
            || count($parts) > 2
            || $hasInvalidPart
            || str_starts_with($parts[0], '-')
            || (isset($parts[1]) && str_starts_with($parts[1], '-'))
            || preg_match('/^[A-Za-z0-9_.-]+(\/[A-Za-z0-9_.-]+)?$/', $name) !== 1
        ) {
            throw new GitHubException('Tên repository không hợp lệ (dùng dạng ten-repo hoặc owner/ten-repo).', 400);
        }

        return $name;
    }
}
