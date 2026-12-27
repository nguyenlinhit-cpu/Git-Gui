<?php

declare(strict_types=1);

namespace App\GitHub\Repositories;

use App\GitHub\GhException;
use App\GitHub\GhRunner;

// Lấy danh sách repository GitHub của tài khoản đang đăng nhập qua `gh repo list`.
final class ListGitHubRepositories
{
    public function __construct(private readonly GhRunner $runner)
    {
    }

    /**
     * @return list<array{
     *   nameWithOwner: string,
     *   description: string,
     *   url: string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   defaultBranch: ?string,
     *   updatedAt: ?string
     * }>
     * @throws GhException
     */
    public function run(int $limit = 30): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new GhException('Số lượng repository (limit) phải từ 1 đến 100.');
        }

        $result = $this->runner->run([
            'repo',
            'list',
            '--limit',
            (string) $limit,
            '--json',
            'nameWithOwner,description,url,isPrivate,isFork,updatedAt,defaultBranchRef',
        ]);

        if (!$result->isSuccess()) {
            $err = trim($result->stderr !== '' ? $result->stderr : $result->stdout);
            throw new GhException(
                $err !== '' ? $err : 'Không lấy được danh sách repository từ GitHub.',
                $result->exitCode,
                $result->stderr,
            );
        }

        return self::parseJson($result->stdout);
    }

    /**
     * @return list<array{
     *   nameWithOwner: string,
     *   description: string,
     *   url: string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   defaultBranch: ?string,
     *   updatedAt: ?string
     * }>
     * @throws GhException
     */
    public static function parseJson(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new GhException('Dữ liệu danh sách repository từ gh không hợp lệ.');
        }

        $repos = [];
        foreach ($decoded as $item) {
            if (!is_array($item) || !is_string($item['nameWithOwner'] ?? null) || !is_string($item['url'] ?? null)) {
                continue;
            }
            $defaultBranch = null;
            if (isset($item['defaultBranchRef']['name']) && is_string($item['defaultBranchRef']['name'])) {
                $defaultBranch = $item['defaultBranchRef']['name'];
            }
            $repos[] = [
                'nameWithOwner' => $item['nameWithOwner'],
                'description' => is_string($item['description'] ?? null) ? $item['description'] : '',
                'url' => $item['url'],
                'isPrivate' => (bool) ($item['isPrivate'] ?? false),
                'isFork' => (bool) ($item['isFork'] ?? false),
                'defaultBranch' => $defaultBranch,
                'updatedAt' => is_string($item['updatedAt'] ?? null) ? $item['updatedAt'] : null,
            ];
        }

        return $repos;
    }
}
