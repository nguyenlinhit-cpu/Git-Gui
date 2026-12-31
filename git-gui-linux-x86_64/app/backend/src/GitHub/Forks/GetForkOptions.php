<?php

declare(strict_types=1);
namespace App\GitHub\Forks;

final class GetForkOptions
{
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $source = $scope['metadata'];
        return $this->repository->destinations($scope) + ['source' => ['owner' => $scope['sourceOwner'], 'name' => $source['name'] ?? $repo,
            'description' => is_string($source['description'] ?? null) ? $source['description'] : '', 'private' => !empty($source['private']),
            'defaultBranch' => is_string($source['default_branch'] ?? null) ? $source['default_branch'] : 'main']];
    }
}
