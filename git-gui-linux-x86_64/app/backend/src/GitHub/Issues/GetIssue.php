<?php

declare(strict_types=1);
namespace App\GitHub\Issues;
final class GetIssue
{
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}
    public function run(string $owner, string $repo, int $number): array
    {
        $scope = $this->repository->open($owner, $repo);
        return $this->repository->normalize($this->repository->read($scope, $number), $scope);
    }
}
