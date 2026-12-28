<?php

declare(strict_types=1);
namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetCommitChecks
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function run(string $owner, string $repo, string $sha): array
    {
        CommitData::sha($sha);
        $scope = $this->access->open($owner, $repo);
        $items = []; $warnings = [];
        foreach (['status' => 'statuses', 'check-runs' => 'check_runs'] as $endpoint => $field) {
            try {
                for ($page = 1; ; $page++) {
                    $data = $this->access->get($scope, 'commits/' . $sha . '/' . $endpoint . '?per_page=100&page=' . $page . ($endpoint === 'check-runs' ? '&filter=latest' : ''));
                    if (!is_array($data[$field] ?? null) || !array_is_list($data[$field])) throw new GitHubException('GitHub trả về danh sách checks không hợp lệ.', 502);
                    foreach ($data[$field] as $check) {
                        $name = $check[$endpoint === 'status' ? 'context' : 'name'] ?? null;
                        if (!is_string($name) || !is_string($check[$endpoint === 'status' ? 'state' : 'status'] ?? null)) throw new GitHubException('GitHub trả về check thiếu tên hoặc trạng thái.', 502);
                        if ($endpoint === 'status') $state = match ($check['state']) {'success' => 'success', 'failure', 'error' => 'failure', default => 'pending'};
                        else $state = $check['status'] !== 'completed' || empty($check['conclusion']) ? 'pending'
                            : (in_array($check['conclusion'], ['success', 'neutral', 'skipped'], true) ? 'success' : 'failure');
                        $items[] = ['name' => $name, 'state' => $state];
                    }
                    if (count($data[$field]) < 100) break;
                }
            } catch (GitHubException $error) {
                if ($error->status === 401) throw $error;
                $warnings[] = 'Không tải được ' . $endpoint . ': ' . $error->getMessage();
            }
        }
        $states = array_column($items, 'state');
        $state = in_array('failure', $states, true) ? 'failure' : ($warnings ? 'unknown' : (in_array('pending', $states, true) ? 'pending' : ($items ? 'success' : 'none')));
        return ['items' => $items, 'state' => $state, 'passed' => count(array_filter($states, static fn ($state) => $state === 'success')), 'total' => count($items), 'warnings' => $warnings];
    }
}
