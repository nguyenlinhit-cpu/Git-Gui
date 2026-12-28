<?php

declare(strict_types=1);
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class DeleteBranch
{
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}
    public function run(string $owner, string $repo, string $name): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        if ($name === ($scope['metadata']['default_branch'] ?? '')) throw new GitHubException('Không thể xóa nhánh mặc định.', 400);
        $branch = $this->repository->branch($scope, $name);
        if (!empty($branch['protected'])) throw new GitHubException('Không thể xóa nhánh đang được bảo vệ.', 403);
        $this->repository->write($scope, 'git/refs/heads/' . rawurlencode($name), 'DELETE');
        return ['name' => $name, 'defaultBranch' => $scope['metadata']['default_branch'] ?? ''];
    }
}
