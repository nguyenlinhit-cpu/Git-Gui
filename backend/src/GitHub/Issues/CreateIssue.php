<?php

declare(strict_types=1);
namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
final class CreateIssue
{
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}
    public function run(string $owner, string $repo, array $input): array
    {
        $scope = $this->repository->open($owner, $repo);
        $payload = $this->repository->content($input);
        if (!isset($payload['title'])) throw new GitHubException('Nhập tiêu đề issue.', 400);
        $payload += $this->repository->metadata($scope, $input);
        $result = $this->repository->access->mutate($scope, 'issues', 'POST', $payload);
        return $this->repository->normalize($result['data'], $scope);
    }
}
