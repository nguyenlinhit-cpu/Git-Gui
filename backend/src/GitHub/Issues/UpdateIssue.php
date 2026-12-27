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
        if (array_key_exists('status', $input) || array_key_exists('state_reason', $input) || array_key_exists('duplicateNumber', $input)) {
            if (!$existing['isOwner']) throw new GitHubException('Chỉ chủ repo được sử dụng menu trạng thái này.', 403);
            $status = $input['status'] ?? null;
            $closedStatuses = ['Done' => 'completed', 'Not planned' => 'not_planned', 'Duplicate' => 'duplicate'];
            if (array_key_exists('status', $input)) {
                if (!is_string($status) || !in_array($status, ['Draft', 'Backlog', 'Todo', 'In progress', 'In review', 'Done', 'Not planned', 'Duplicate'], true)) {
                    throw new GitHubException('Trạng thái issue không hợp lệ.', 400);
                }
                $statuses = $this->repository->access->get($scope, 'planning-statuses');
                if (!array_is_list($statuses)) throw new GitHubException('GitHub trả về danh sách trạng thái không hợp lệ.', 502);
                if ($status !== 'Draft' && !in_array($status, array_column($statuses, 'name'), true)) throw new GitHubException('Repository không hỗ trợ trạng thái đã chọn.', 400);
                $state = isset($closedStatuses[$status]) ? 'closed' : 'open';
                if (isset($input['state']) && $input['state'] !== $state) throw new GitHubException('Trạng thái và trạng thái đóng/mở issue không khớp.', 400);
                $payload['status'] = $status;
                $payload['state'] = $state;
                $payload['state_reason'] = $closedStatuses[$status] ?? 'reopened';
            }
            if (array_key_exists('state_reason', $input)) {
                if (!in_array($input['state_reason'], ['completed', 'not_planned', 'duplicate'], true) || ($payload['state'] ?? null) !== 'closed'
                    || ($status !== null && $input['state_reason'] !== ($closedStatuses[$status] ?? null))) throw new GitHubException('Lý do đóng issue không hợp lệ.', 400);
                $payload['state_reason'] = $input['state_reason'];
            }
            if (($payload['state_reason'] ?? '') === 'duplicate') {
                $duplicate = $input['duplicateNumber'] ?? null;
                if (!is_int($duplicate) || $duplicate < 1 || $duplicate === $number) throw new GitHubException('Chọn số issue gốc hợp lệ, khác issue hiện tại.', 400);
                $target = $this->repository->read($scope, $duplicate);
                if (!is_int($target['id'] ?? null)) throw new GitHubException('GitHub trả về issue gốc thiếu ID.', 502);
                $payload['duplicate_issue_id'] = $target['id'];
            } elseif (array_key_exists('duplicateNumber', $input)) throw new GitHubException('Chỉ chọn issue gốc khi đóng dưới dạng Duplicate.', 400);
        }
        if (!$payload) throw new GitHubException('Không có thông tin issue cần cập nhật.', 400);
        return $this->repository->normalize($this->repository->access->mutate($scope, 'issues/' . $number, 'PATCH', $payload)['data'], $scope);
    }
}
