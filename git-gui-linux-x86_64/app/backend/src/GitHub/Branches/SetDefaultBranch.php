<?php

declare(strict_types=1);
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class SetDefaultBranch
{
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    public function run(string $owner, string $repo, string $name): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        if (empty($scope['metadata']['permissions']['admin'])) {
            throw new GitHubException('Cần quyền quản trị repository để đổi nhánh mặc định.', 403);
        }
        $this->repository->branch($scope, $name);
        $previous = $scope['metadata']['default_branch'] ?? '';
        if ($previous !== $name) $this->repository->write($scope, '', 'PATCH', ['default_branch' => $name]);
        return ['name' => $name, 'previousDefault' => $previous, 'changed' => $previous !== $name];
    }
}
