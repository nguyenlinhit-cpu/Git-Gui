<?php

declare(strict_types=1);

namespace App\GitHub\Status;

use App\GitHub\GhException;
use App\GitHub\GhLocator;
use App\GitHub\GhRunner;

// Kiểm tra môi trường GitHub CLI (`gh`): cài đặt, phiên bản, đăng nhập và repo GitHub liên kết.
final class CheckGitHubEnvironment
{
    public function __construct(
        private readonly GhLocator $locator,
        private readonly int $timeout = 30,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function run(?string $cwd = null): array
    {
        try {
            $ghPath = $this->locator->locate();
            $version = $this->locator->version();
        } catch (GhException $ex) {
            return [
                'installed' => false,
                'ghPath' => null,
                'version' => null,
                'authenticated' => false,
                'host' => null,
                'account' => null,
                'protocol' => null,
                'scopes' => null,
                'authMessage' => $ex->getMessage(),
                'repo' => null,
                'repoError' => null,
            ];
        }

        $runner = new GhRunner($ghPath, $this->timeout);
        $auth = $this->readAuthStatus($runner);
        $repoInfo = ($auth['authenticated'] && $cwd !== null && is_dir($cwd))
            ? $this->readCurrentRepo($runner, $cwd)
            : [
                'repo' => null,
                'error' => $auth['authenticated']
                    ? 'Chưa mở repository Git hợp lệ.'
                    : 'Cần đăng nhập `gh auth login` để đọc thông tin repo GitHub.',
            ];

        return [
            'installed' => true,
            'ghPath' => $ghPath,
            'version' => $version,
            'authenticated' => $auth['authenticated'],
            'host' => $auth['host'],
            'account' => $auth['account'],
            'protocol' => $auth['protocol'],
            'scopes' => $auth['scopes'],
            'authMessage' => $auth['message'],
            'repo' => $repoInfo['repo'],
            'repoError' => $repoInfo['error'],
        ];
    }

    /**
     * @return array{
     *   authenticated: bool,
     *   host: ?string,
     *   account: ?string,
     *   protocol: ?string,
     *   scopes: ?string,
     *   message: ?string
     * }
     */
    private function readAuthStatus(GhRunner $runner): array
    {
        $result = $runner->run(['auth', 'status', '--json', 'hosts']);
        if ($result->isSuccess()) {
            $parsed = self::parseAuthStatusJson($result->stdout);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        // Phiên bản `gh` cũ hơn chưa có `--json` cho `auth status`, đọc fallback dạng text.
        if (str_contains($result->stderr, 'unknown flag')) {
            $fallback = $runner->run(['auth', 'status']);
            return self::parseAuthStatusText(
                trim($fallback->stdout . "\n" . $fallback->stderr),
                $fallback->isSuccess(),
            );
        }

        $combined = trim($result->stdout . "\n" . $result->stderr);

        return [
            'authenticated' => false,
            'host' => null,
            'account' => null,
            'protocol' => null,
            'scopes' => null,
            'message' => $combined !== '' ? $combined : 'Chưa đăng nhập GitHub CLI. Hãy chạy `gh auth login`.',
        ];
    }

    /**
     * @return array{repo: ?array<string, mixed>, error: ?string}
     */
    private function readCurrentRepo(GhRunner $runner, string $cwd): array
    {
        try {
            $result = $runner->run(
                ['repo', 'view', '--json', 'nameWithOwner,url,defaultBranchRef,isPrivate,isFork,viewerPermission'],
                $cwd,
                min($this->timeout, 15),
            );
        } catch (GhException $ex) {
            return ['repo' => null, 'error' => $ex->getMessage()];
        }

        if (!$result->isSuccess()) {
            $err = trim($result->stderr !== '' ? $result->stderr : $result->stdout);
            return ['repo' => null, 'error' => $err !== '' ? $err : 'Repository hiện tại chưa liên kết GitHub.'];
        }

        $repo = self::parseRepoViewJson($result->stdout);
        if ($repo === null) {
            return ['repo' => null, 'error' => 'Dữ liệu repo trả về từ gh không hợp lệ.'];
        }

        return ['repo' => $repo, 'error' => null];
    }

    /**
     * @return ?array{
     *   authenticated: bool,
     *   host: ?string,
     *   account: ?string,
     *   protocol: ?string,
     *   scopes: ?string,
     *   message: ?string
     * }
     */
    public static function parseAuthStatusJson(string $json): ?array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !isset($decoded['hosts']) || !is_array($decoded['hosts'])) {
            return null;
        }

        $hosts = $decoded['hosts'];
        $orderedHosts = isset($hosts['github.com'])
            ? ['github.com' => $hosts['github.com']] + $hosts
            : $hosts;

        $fallbackEntry = null;
        foreach ($orderedHosts as $hostName => $entries) {
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                if (!is_array($entry) || ($entry['state'] ?? '') !== 'success') {
                    continue;
                }
                if (($entry['active'] ?? false) === true) {
                    return self::formatAuthEntry((string) ($entry['host'] ?? $hostName), $entry);
                }
                $fallbackEntry ??= [(string) ($entry['host'] ?? $hostName), $entry];
            }
        }

        if ($fallbackEntry !== null) {
            return self::formatAuthEntry($fallbackEntry[0], $fallbackEntry[1]);
        }

        return [
            'authenticated' => false,
            'host' => null,
            'account' => null,
            'protocol' => null,
            'scopes' => null,
            'message' => 'Chưa có tài khoản GitHub nào đang đăng nhập.',
        ];
    }

    /**
     * @return array{
     *   authenticated: bool,
     *   host: ?string,
     *   account: ?string,
     *   protocol: ?string,
     *   scopes: ?string,
     *   message: ?string
     * }
     */
    public static function parseAuthStatusText(string $output, bool $commandSucceeded): array
    {
        $account = null;
        $host = null;
        if (preg_match('/Logged in to\s+([^\s]+)\s+account\s+([^\s(]+)/i', $output, $m) === 1) {
            $host = $m[1];
            $account = $m[2];
        }

        $protocol = null;
        if (preg_match('/Git operations protocol:\s*([^\s\n]+)/i', $output, $m) === 1) {
            $protocol = $m[1];
        }

        $scopes = null;
        if (preg_match('/Token scopes:\s*(.+)/i', $output, $m) === 1) {
            $scopes = trim(str_replace("'", '', $m[1]));
        }

        $authenticated = $commandSucceeded && $account !== null;

        return [
            'authenticated' => $authenticated,
            'host' => $authenticated ? $host : null,
            'account' => $authenticated ? $account : null,
            'protocol' => $authenticated ? $protocol : null,
            'scopes' => $authenticated ? $scopes : null,
            'message' => $authenticated
                ? null
                : ($output !== '' ? $output : 'Chưa đăng nhập GitHub CLI. Hãy chạy `gh auth login`.'),
        ];
    }

    /**
     * @return ?array{
     *   nameWithOwner: string,
     *   url: string,
     *   defaultBranch: ?string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   viewerPermission: ?string
     * }
     */
    public static function parseRepoViewJson(string $json): ?array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !is_string($decoded['nameWithOwner'] ?? null) || !is_string($decoded['url'] ?? null)) {
            return null;
        }

        $defaultBranch = null;
        if (isset($decoded['defaultBranchRef']['name']) && is_string($decoded['defaultBranchRef']['name'])) {
            $defaultBranch = $decoded['defaultBranchRef']['name'];
        }

        return [
            'nameWithOwner' => $decoded['nameWithOwner'],
            'url' => $decoded['url'],
            'defaultBranch' => $defaultBranch,
            'isPrivate' => (bool) ($decoded['isPrivate'] ?? false),
            'isFork' => (bool) ($decoded['isFork'] ?? false),
            'viewerPermission' => is_string($decoded['viewerPermission'] ?? null) ? $decoded['viewerPermission'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $entry
     * @return array{
     *   authenticated: bool,
     *   host: string,
     *   account: ?string,
     *   protocol: ?string,
     *   scopes: ?string,
     *   message: null
     * }
     */
    private static function formatAuthEntry(string $host, array $entry): array
    {
        return [
            'authenticated' => true,
            'host' => $host,
            'account' => is_string($entry['login'] ?? null) ? $entry['login'] : null,
            'protocol' => is_string($entry['gitProtocol'] ?? null) ? $entry['gitProtocol'] : null,
            'scopes' => is_string($entry['scopes'] ?? null) ? $entry['scopes'] : null,
            'message' => null,
        ];
    }
}
