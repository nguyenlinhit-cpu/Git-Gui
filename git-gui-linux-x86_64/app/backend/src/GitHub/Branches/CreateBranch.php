<?php

declare(strict_types=1);
namespace App\GitHub\Branches;

final class CreateBranch
{
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}
    public function run(string $owner, string $repo, string $name, string $source): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        $branch = $this->repository->branch($scope, $source);
        $this->repository->write($scope, 'git/refs', 'POST', ['ref' => 'refs/heads/' . $name, 'sha' => $branch['commit']['sha']]);
        return ['name' => $name];
    }
}
