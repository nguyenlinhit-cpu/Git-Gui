<?php

declare(strict_types=1);

namespace App\GitHub;

use App\Git\GitRepository;

final class ResolveGitHubPushTarget
{
    public function __construct(private readonly GitHubSessionStore $store = new GitHubSessionStore(), private readonly ?GitHubCliClient $cli = null) {}

    public function run(GitRepository $repository, string $owner, string $name, bool $authenticate): array
    {
        if (!preg_match('/\A[A-Za-z0-9-]+\z/', $owner) || !preg_match('/\A[A-Za-z0-9_.-]+\z/', $name) || in_array($name, ['.', '..'], true)) {
            throw new GitHubException('Tên tài khoản hoặc repository không hợp lệ.', 400);
        }
        $token = $this->store->loadToken();
        if ($token === null) throw new GitHubException('Hãy đăng nhập GitHub trước khi push.', 401);
        $remote = null;
        foreach (explode("\n", trim($repository->runOrFail(['remote'])->stdout)) as $candidate) {
            if ($candidate === '') continue;
            $urls = $repository->runOrFail(['remote', 'get-url', '--push', '--all', $candidate]);
            $url = trim($urls->stdout);
            if (preg_match('~\A(?:https://github\.com/|git@github\.com:|ssh://git@github\.com/)([^/]+)/([^/]+?)(?:\.git)?\z~i', $url, $match)
                && strcasecmp($match[1], $owner) === 0 && strcasecmp($match[2], $name) === 0) {
                $remote = $candidate;
                break;
            }
        }
        // Keep tracking refs for an unrelated destination separate from the source repository's remotes.
        $remote ??= 'git-gui/' . strtolower($owner . '/' . $name);
        $env = [];
        if ($authenticate) {
            if ($token === 'gh-cli') $token = ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->readAuthToken();
            if (!$token) throw new GitHubException('Không đọc được phiên GitHub. Hãy đăng nhập lại.', 401);
            // PHP drops empty env values; quote the empty helper inside a nonempty config string.
            $env = ['GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'http.https://github.com/.extraHeader',
                'GIT_CONFIG_VALUE_0' => 'AUTHORIZATION: basic ' . base64_encode('x-access-token:' . $token),
                'GIT_CONFIG_PARAMETERS' => "'credential.helper='"];
        }
        return ['url' => "https://github.com/{$owner}/{$name}.git", 'remote' => $remote, 'env' => $env];
    }
}
