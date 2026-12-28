<?php

declare(strict_types=1);
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class RenameBranch
{
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}
    public function run(string $owner, string $repo, string $name, string $newName): array
    {
        BranchRepository::validateName($name);
        BranchRepository::validateName($newName);
        if ($name === $newName) throw new GitHubException('Tên mới phải khác tên nhánh hiện tại.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        $branch = $this->repository->branch($scope, $name);
        if (($name === ($scope['metadata']['default_branch'] ?? '') || !empty($branch['protected'])) && empty($scope['metadata']['permissions']['admin'])) {
            throw new GitHubException('Cần quyền quản trị để đổi tên nhánh mặc định hoặc nhánh được bảo vệ.', 403);
        }
        $this->repository->write($scope, 'branches/' . rawurlencode($name) . '/rename', 'POST', ['new_name' => $newName]);
        return ['oldName' => $name, 'name' => $newName];
    }
}
