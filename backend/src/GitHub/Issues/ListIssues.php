<?php

declare(strict_types=1);
namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class ListIssues
{
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}
    public function run(string $owner, string $repo, string $state = 'open', string $query = '', string $label = '', int $page = 1, array $filters = []): array
    {
        if (!in_array($state, ['open', 'closed'], true) || $page < 1 || $page > 34) throw new GitHubException('Trạng thái hoặc trang issue không hợp lệ.', 400);
        LabelInput::text($query, 256);
        if ($label !== '') LabelInput::name($label);
        $scope = $this->repository->open($owner, $repo);
        $quote = static fn (string $value): string => '"' . str_replace(['"', '\\', "\n", "\r"], ' ', $value) . '"';
        $q = 'repo:' . $owner . '/' . $repo . ' is:issue';
        if (trim($query) !== '') $q .= ' ' . $quote(trim($query)) . ' in:title,body';
        if ($label !== '') $q .= ' label:' . $quote($label);
        foreach (['author', 'assignee', 'type'] as $field) {
            $value = $filters[$field] ?? '';
            if (!is_string($value)) throw new GitHubException('Bộ lọc issue không hợp lệ.', 400);
            LabelInput::text($value, 100);
            if ($value !== '') $q .= ' ' . $field . ':' . $quote($value);
        }
        $sort = $filters['sort'] ?? 'created-desc';
        if (!in_array($sort, ['created-desc', 'created-asc', 'updated-desc', 'comments-desc'], true)) throw new GitHubException('Cách sắp xếp issue không hợp lệ.', 400);
        [$sortField, $order] = explode('-', $sort);
        $result = $this->repository->access->searchIssues($scope, $q . ' state:' . $state, $page, 30, $sortField, $order);
        $otherState = $state === 'open' ? 'closed' : 'open';
        $other = $this->repository->access->searchIssues($scope, $q . ' state:' . $otherState, 1, 1);
        if (!is_array($result['items'] ?? null) || !is_int($result['total_count'] ?? null) || !is_int($other['total_count'] ?? null)) {
            throw new GitHubException('GitHub trả về kết quả tìm issue không hợp lệ.', 502);
        }
        $items = [];
        foreach ($result['items'] as $issue) {
            if (!is_array($issue) || isset($issue['pull_request'])) continue;
            $path = is_string($issue['repository_url'] ?? null) ? parse_url($issue['repository_url'], PHP_URL_PATH) : '';
            if (strcasecmp((string) $path, '/' . $scope['path']) !== 0) continue;
            $items[] = $this->repository->normalize($issue, $scope);
        }
        return ['items' => $items, 'total' => $result['total_count'], 'counts' => [$state => $result['total_count'], $otherState => $other['total_count']],
            'page' => $page, 'hasNext' => $page * 30 < min(1000, $result['total_count']), 'limited' => $result['total_count'] > 1000,
            'incomplete' => !empty($result['incomplete_results']), 'canCreate' => empty($scope['metadata']['archived'])];
    }
}
