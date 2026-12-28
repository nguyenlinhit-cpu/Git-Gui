<?php

declare(strict_types=1);
namespace App\GitHub\Issues;
use App\GitHub\Repository\RepositoryAccess;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class IssueRepository
{
    public function __construct(public readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function open(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        if (($scope['metadata']['has_issues'] ?? true) === false) throw new GitHubException('Repository chưa bật Issues.', 410);
        return $scope;
    }
    public function read(array $scope, int $number): array
    {
        if ($number < 1) throw new GitHubException('Số issue không hợp lệ.', 400);
        $issue = $this->access->get($scope, 'issues/' . $number);
        if (isset($issue['pull_request'])) throw new GitHubException('Đây là pull request, không phải issue.', 400);
        return $issue;
    }
    public function normalize(array $issue, array $scope): array
    {
        if (!is_int($issue['number'] ?? null) || !is_string($issue['title'] ?? null)) throw new GitHubException('GitHub trả về issue không hợp lệ.', 502);
        $author = is_string($issue['user']['login'] ?? null) ? $issue['user']['login'] : '';
        $owner = $scope['metadata']['owner']['login'] ?? $scope['owner'];
        $isOwner = $scope['viewer'] !== '' && strcasecmp($scope['viewer'], $owner) === 0;
        return ['isOwner' => $isOwner, 'authorIsOwner' => $author !== '' && strcasecmp($author, $owner) === 0,
            'canComment' => $scope['viewer'] !== '' && empty($scope['metadata']['archived']) && (empty($issue['locked']) || $scope['canWrite']),
            'locked' => !empty($issue['locked']),
            'planningStatus' => is_string($issue['status'] ?? null) ? $issue['status'] : (is_string($issue['status']['name'] ?? null) ? $issue['status']['name'] : null),
            'number' => $issue['number'], 'title' => $issue['title'], 'body' => is_string($issue['body'] ?? null) ? $issue['body'] : '',
            'state' => ($issue['state'] ?? '') === 'closed' ? 'closed' : 'open', 'stateReason' => $issue['state_reason'] ?? null,
            'author' => $author, 'createdAt' => $issue['created_at'] ?? '', 'updatedAt' => $issue['updated_at'] ?? '',
            'url' => is_string($issue['html_url'] ?? null) ? $issue['html_url'] : '', 'comments' => (int) ($issue['comments'] ?? 0),
            'labels' => array_map(LabelInput::normalize(...), array_values(array_filter($issue['labels'] ?? [], 'is_array'))),
            'assignees' => array_values(array_filter(array_column($issue['assignees'] ?? [], 'login'), 'is_string')),
            'type' => is_string($issue['type']['name'] ?? null) ? $issue['type']['name'] : null,
            'canEdit' => empty($scope['metadata']['archived']) && ($scope['canManageIssues'] || ($author !== '' && strcasecmp($author, $scope['viewer']) === 0))];
    }
    public function content(array $input): array
    {
        $payload = [];
        foreach (['title' => 256, 'body' => 65536] as $field => $limit) if (array_key_exists($field, $input)) {
            if (!is_string($input[$field])) throw new GitHubException('Nội dung issue phải là văn bản.', 400);
            LabelInput::text($input[$field], $limit, $field === 'title');
            $payload[$field] = $field === 'title' ? trim($input[$field]) : $input[$field];
        }
        return $payload;
    }
    public function metadata(array $scope, array $input, array $existing = []): array
    {
        $fields = array_intersect_key($input, array_flip(['labels', 'assignees', 'type']));
        if (!$fields) return [];
        if (!$scope['canWrite']) throw new GitHubException('Cần quyền ghi để đặt label, assignee hoặc loại issue.', 403);
        foreach (['labels' => 'labels', 'assignees' => 'assignees'] as $field => $endpoint) if (array_key_exists($field, $fields)) {
            if (!is_array($fields[$field]) || !array_is_list($fields[$field]) || count($fields[$field]) > 100) throw new GitHubException('Danh sách ' . $field . ' không hợp lệ.', 400);
            foreach ($fields[$field] as $value) if (!is_string($value) || $value === '') throw new GitHubException('Giá trị ' . $field . ' không hợp lệ.', 400);
            $available = $this->access->all($scope, $endpoint);
            if ($field === 'labels') $available = array_filter($available, static fn ($label) => empty($label['archived_at']) || in_array($label['name'], array_column($existing['labels'] ?? [], 'name'), true));
            $names = array_column($available, $field === 'labels' ? 'name' : 'login');
            if (array_diff($fields[$field], $names)) throw new GitHubException('Label hoặc assignee không còn khả dụng. Hãy tải lại các lựa chọn.', 400);
            $fields[$field] = array_values(array_unique($fields[$field]));
        }
        if (array_key_exists('type', $fields) && $fields['type'] !== null) {
            if (!is_string($fields['type'])) throw new GitHubException('Loại issue không hợp lệ.', 400);
            $types = $this->access->get($scope, 'issue-types');
            $types = array_filter($types, static fn ($type) => ($type['is_enabled'] ?? true) !== false);
            if (!in_array($fields['type'], array_column($types, 'name'), true)) throw new GitHubException('Loại issue không được repo hỗ trợ.', 400);
        }
        return $fields;
    }
}
