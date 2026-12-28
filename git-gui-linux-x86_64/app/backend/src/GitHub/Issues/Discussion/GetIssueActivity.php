<?php

declare(strict_types=1);
namespace App\GitHub\Issues\Discussion;

use App\GitHub\GitHubException;
use App\GitHub\Issues\IssueRepository;

final class GetIssueActivity
{
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    public function run(string $owner, string $repo, int $number, int $page = 1): array
    {
        if ($page < 1 || $page > 10000) throw new GitHubException('Trang lịch sử issue không hợp lệ.', 400);
        $scope = $this->repository->open($owner, $repo);
        $this->repository->read($scope, $number);
        $items = $this->repository->access->get($scope, 'issues/' . $number . '/timeline?per_page=50&page=' . $page);
        if (!array_is_list($items)) throw new GitHubException('GitHub trả về lịch sử issue không hợp lệ.', 502);
        $events = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['event'] ?? null)) throw new GitHubException('GitHub trả về sự kiện issue không hợp lệ.', 502);
            $user = $item['event'] === 'commented' ? ($item['user'] ?? []) : ($item['actor'] ?? []);
            $events[] = ['event' => $item['event'], 'author' => is_string($user['login'] ?? null) ? $user['login'] : '',
                'createdAt' => is_string($item['created_at'] ?? null) ? $item['created_at'] : '',
                'body' => $item['event'] === 'commented' && is_string($item['body'] ?? null) ? $item['body'] : '',
                'url' => is_string($item['html_url'] ?? null) ? $item['html_url'] : '',
                'assignee' => is_string($item['assignee']['login'] ?? null) ? $item['assignee']['login'] : '',
                'label' => is_string($item['label']['name'] ?? null) ? $item['label']['name'] : '',
                'title' => is_string($item['rename']['to'] ?? null) ? $item['rename']['to'] : '',
                'sourceTitle' => is_string($item['source']['issue']['title'] ?? null) ? $item['source']['issue']['title'] : '',
                'sourceUrl' => is_string($item['source']['issue']['html_url'] ?? null) ? $item['source']['issue']['html_url'] : ''];
        }
        return ['items' => $events, 'page' => $page, 'hasNext' => count($items) === 50];
    }
}
