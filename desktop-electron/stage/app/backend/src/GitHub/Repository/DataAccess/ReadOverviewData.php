<?php

declare(strict_types=1);

namespace App\GitHub\Repository\DataAccess;

use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryInput;

final class ReadOverviewData
{
    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    public function fetchEntries(string $token, string $owner, string $repo, string $branch, string $path): array
    {
        $encodedPath = $path !== '' ? '/' . RepositoryInput::encodeRepoPath($path) : '';
        $endpoint = "repos/{$owner}/{$repo}/contents{$encodedPath}?ref=" . rawurlencode($branch);
        try {
            $raw = $this->gateway->apiGet($token, $endpoint);
        } catch (GitHubException $ex) {
            // Repo mới tạo chưa có commit nào sẽ trả 404 ở thư mục gốc -> coi như danh sách trống.
            if ($ex->status === 404 && $path === '') {
                return [];
            }
            throw $ex;
        }

        if (!array_is_list($raw)) {
            return [];
        }

        $entries = [];
        foreach ($raw as $item) {
            if (!is_array($item) || !is_string($item['name'] ?? null) || $item['name'] === '') {
                continue;
            }
            $entries[] = [
                'name' => $item['name'],
                'path' => is_string($item['path'] ?? null) ? $item['path'] : $item['name'],
                'type' => is_string($item['type'] ?? null) ? $item['type'] : 'file',
                'size' => isset($item['size']) && is_numeric($item['size']) ? (int) $item['size'] : 0,
            ];
        }

        // Sắp xếp giống GitHub web: thư mục (dir) luôn đứng trên tệp (file), cùng nhóm xếp theo tên A->Z.
        usort($entries, static function (array $a, array $b): int {
            $aDir = $a['type'] === 'dir' ? 0 : 1;
            $bDir = $b['type'] === 'dir' ? 0 : 1;
            if ($aDir !== $bDir) {
                return $aDir <=> $bDir;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $entries;
    }

    public function fetchLatestCommit(string $token, string $owner, string $repo, string $branch, string $path): ?array
    {
        $endpoint = "repos/{$owner}/{$repo}/commits?sha=" . rawurlencode($branch) . '&per_page=1'
            . ($path !== '' ? '&path=' . rawurlencode($path) : '');
        try {
            $list = $this->gateway->apiGet($token, $endpoint);
        } catch (GitHubException) {
            return null;
        }
        if (!array_is_list($list) || !is_array($list[0] ?? null)) {
            return null;
        }

        $first = $list[0];
        $sha = is_string($first['sha'] ?? null) ? $first['sha'] : '';
        $commit = is_array($first['commit'] ?? null) ? $first['commit'] : [];
        $authorObj = is_array($first['author'] ?? null) ? $first['author'] : [];
        $commitAuthor = is_array($commit['author'] ?? null) ? $commit['author'] : [];
        $fullMessage = is_string($commit['message'] ?? null) ? trim($commit['message']) : '';
        // Chỉ lấy dòng tiêu đề đầu tiên của commit message để hiển thị gọn trên 1 dòng.
        $subject = $fullMessage !== '' ? (explode("\n", $fullMessage, 2)[0]) : '';

        return [
            'sha' => $sha,
            'shortSha' => substr($sha, 0, 7),
            'message' => $subject,
            'author' => is_string($authorObj['login'] ?? null) && $authorObj['login'] !== ''
                ? $authorObj['login']
                : (is_string($commitAuthor['name'] ?? null) ? $commitAuthor['name'] : ''),
            'authorAvatar' => is_string($authorObj['avatar_url'] ?? null) ? $authorObj['avatar_url'] : '',
            'date' => is_string($commitAuthor['date'] ?? null) ? $commitAuthor['date'] : null,
        ];
    }

    public function fetchBranches(string $token, string $owner, string $repo, string $fallbackBranch): array
    {
        try {
            $raw = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}/branches?per_page=100");
        } catch (GitHubException) {
            return ['names' => [$fallbackBranch], 'shas' => []];
        }
        if (!array_is_list($raw)) {
            return ['names' => [$fallbackBranch], 'shas' => []];
        }
        $names = [];
        $shas = [];
        foreach ($raw as $b) {
            if (!is_array($b) || !is_string($b['name'] ?? null) || $b['name'] === '') {
                continue;
            }
            $name = $b['name'];
            $names[] = $name;
            $sha = is_array($b['commit'] ?? null) && is_string($b['commit']['sha'] ?? null) ? trim($b['commit']['sha']) : '';
            if ($sha !== '') {
                $shas[$name] = $sha;
            }
        }
        if ($names === []) {
            return ['names' => [$fallbackBranch], 'shas' => []];
        }
        // Đảm bảo nhánh hiện đang xem luôn xuất hiện trong hộp chọn nhánh.
        if (!in_array($fallbackBranch, $names, true)) {
            array_unshift($names, $fallbackBranch);
        }

        return ['names' => $names, 'shas' => $shas];
    }

    public function fetchTagsCount(string $token, string $owner, string $repo): int
    {
        try {
            $raw = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}/tags?per_page=100");
        } catch (GitHubException) {
            return 0;
        }

        return array_is_list($raw) ? count($raw) : 0;
    }

    public function fetchContributors(string $token, string $owner, string $repo): array
    {
        try {
            $raw = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}/contributors?per_page=10");
        } catch (GitHubException) {
            return [];
        }
        if (!array_is_list($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $c) {
            if (!is_array($c) || !is_string($c['login'] ?? null) || $c['login'] === '') {
                continue;
            }
            $result[] = [
                'login' => $c['login'],
                'avatarUrl' => is_string($c['avatar_url'] ?? null) ? $c['avatar_url'] : '',
                'contributions' => isset($c['contributions']) && is_numeric($c['contributions']) ? (int) $c['contributions'] : 0,
                'htmlUrl' => is_string($c['html_url'] ?? null) ? $c['html_url'] : ('https://github.com/' . rawurlencode($c['login'])),
            ];
        }

        return $result;
    }
}
