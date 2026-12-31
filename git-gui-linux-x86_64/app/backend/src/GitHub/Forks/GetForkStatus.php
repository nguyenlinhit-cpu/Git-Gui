<?php

declare(strict_types=1);
namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class GetForkStatus
{
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    public function run(string $owner, string $repo, string $destination, string $name, int $id): array
    {
        $destination = ForkInput::login($destination);
        $name = ForkInput::name($name);
        if ($id < 1) throw new GitHubException('ID fork không hợp lệ.', 400);
        $scope = $this->repository->open($owner, $repo);
        $raw = $this->repository->find($scope, $destination, $name);
        if ($raw === null) return ['ready' => false];
        $target = $this->repository->target($raw, $scope, $destination, $name);
        if ($target['id'] !== $id) throw new GitHubException('Repository đích đã thay đổi. Không mở repo không khớp fork vừa tạo.', 409);
        return ['ready' => $this->repository->ready($scope, $target), 'repository' => $target];
    }
}
