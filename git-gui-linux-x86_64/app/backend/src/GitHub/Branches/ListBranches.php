<?php

declare(strict_types=1);
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class ListBranches
{
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $branches = [];
        for ($page = 1; ; $page++) {
            $items = $this->repository->get($scope, 'branches?per_page=100&page=' . $page);
            if (!array_is_list($items)) throw new GitHubException('Danh sách nhánh GitHub không hợp lệ.', 502);
            foreach ($items as $item) {
                if (!is_array($item) || !is_string($item['name'] ?? null) || !is_string($item['commit']['sha'] ?? null)) {
                    throw new GitHubException('Danh sách nhánh thiếu tên hoặc commit.', 502);
                }
                $branches[] = ['name' => $item['name'], 'sha' => $item['commit']['sha'], 'protected' => !empty($item['protected'])];
            }
            if (count($items) < 100) break;
        }
        return ['branches' => $branches, 'defaultBranch' => $scope['metadata']['default_branch'] ?? '',
            'canWrite' => $scope['canWrite'], 'canAdmin' => !empty($scope['metadata']['permissions']['admin'])];
    }
}
