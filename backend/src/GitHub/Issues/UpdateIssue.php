<?php

declare(strict_types=1);
namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
final class UpdateIssue
{
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}
    public function run(string $owner, string $repo, int $number, array $input): array
    {
        $scope = $this->repository->open($owner, $repo);
        $existing = $this->repository->normalize($this->repository->read($scope, $number), $scope);
        if (!$existing['canEdit']) throw new GitHubException('Bạn không có quyền sửa hoặc đóng/mở issue này.', 403);
        $payload = $this->repository->content($input) + $this->repository->metadata($scope, $input, $existing);
        if (array_key_exists('state', $input)) {
            if (!in_array($input['state'], ['open', 'closed'], true)) throw new GitHubException('Trạng thái issue không hợp lệ.', 400);
            $payload['state'] = $input['state'];
            $payload['state_reason'] = $input['state'] === 'open' ? 'reopened' : 'completed';
        }
        if (!$payload) throw new GitHubException('Không có thông tin issue cần cập nhật.', 400);
        return $this->repository->normalize($this->repository->access->mutate($scope, 'issues/' . $number, 'PATCH', $payload)['data'], $scope);
    }
}
