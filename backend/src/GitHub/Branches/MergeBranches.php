<?php

declare(strict_types=1);
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class MergeBranches
{
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}
    public function run(string $owner, string $repo, string $source, string $target): array
    {
        BranchRepository::validateName($source);
        BranchRepository::validateName($target);
        if ($source === $target) throw new GitHubException('Chọn hai nhánh khác nhau để gộp.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        $head = $this->repository->branch($scope, $source);
        $this->repository->branch($scope, $target);
        $result = $this->repository->write($scope, 'merges', 'POST', ['base' => $target, 'head' => $head['commit']['sha']]);
        return ['source' => $source, 'target' => $target, 'merged' => $result['status'] !== 204];
    }
}
