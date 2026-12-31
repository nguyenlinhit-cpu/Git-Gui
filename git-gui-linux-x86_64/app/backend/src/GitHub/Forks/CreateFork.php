<?php

declare(strict_types=1);
namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class CreateFork
{
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    public function run(string $owner, string $repo, string $destination, string $name, string $description, bool $defaultBranchOnly): array
    {
        $destination = ForkInput::login($destination);
        $name = ForkInput::name($name);
        $description = ForkInput::description($description);
        $scope = $this->repository->open($owner, $repo);
        $options = $this->repository->destinations($scope);
        $selected = null;
        foreach ($options['owners'] as $candidate) if (strcasecmp($candidate['login'], $destination) === 0) $selected = $candidate;
        if ($selected === null) throw new GitHubException('Bạn không có tư cách thành viên hoạt động ở tài khoản/tổ chức đích, hoặc chưa có quyền đọc danh sách tổ chức.', 403);
        $destination = $selected['login'];
        $existing = $this->repository->find($scope, $destination, $name);
        if ($existing !== null) return ['repository' => $this->repository->target($existing, $scope, $destination, $name), 'existing' => true, 'warning' => null];
        $payload = ['name' => $name, 'default_branch_only' => $defaultBranchOnly];
        if ($selected['type'] === 'Organization') $payload['organization'] = $destination;
        $raw = $this->repository->create($scope, $payload);
        $target = $this->repository->target($raw, $scope, $destination, $name, false);
        $warning = null;
        if ($description !== trim((string) ($scope['metadata']['description'] ?? ''))) {
            try { $this->repository->describe($scope, $target, $description); }
            catch (GitHubException $error) {
                $warning = 'Fork đã được tạo nhưng chưa cập nhật được mô tả: ' . $error->getMessage();
                error_log('Git GUI: Fork description update failed (HTTP ' . $error->status . ').');
            }
        }
        return ['repository' => $target, 'existing' => false, 'warning' => $warning];
    }
}
