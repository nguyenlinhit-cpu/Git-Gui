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
        if (array_key_exists('status', $input)) {
            if (!is_string($input['status']) || !in_array($input['status'], ['Draft', 'Backlog', 'Todo', 'In progress', 'In review'], true)) {
                throw new GitHubException('Trạng thái tạo issue không hợp lệ.', 400);
            }
            if (!$scope['canWrite']) throw new GitHubException('Cần quyền ghi để chọn trạng thái issue.', 403);
            $statuses = $this->repository->access->get($scope, 'planning-statuses');
            if ($input['status'] !== 'Draft' && !in_array($input['status'], array_column($statuses, 'name'), true)) {
                throw new GitHubException('Repository không hỗ trợ trạng thái đã chọn.', 400);
            }
            $payload['status'] = $input['status'];
        }
        $result = $this->repository->access->mutate($scope, 'issues', 'POST', $payload);
        return $this->repository->normalize($result['data'], $scope);
    }
}
