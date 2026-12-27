<?php

declare(strict_types=1);
namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class GetIssueOptions
{
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $result = ['labels' => [], 'assignees' => [], 'types' => [], 'labelsReady' => false, 'assigneesReady' => false,
            'typesSupported' => false, 'warnings' => [], 'viewer' => $scope['viewer'], 'canCreate' => empty($scope['metadata']['archived']),
            'canConfigure' => $scope['canWrite'], 'canManageLabels' => $scope['canWrite']];
        foreach (['labels', 'assignees', 'types'] as $field) {
            try {
                $items = $field === 'types' ? $this->repository->access->get($scope, 'issue-types') : $this->repository->access->all($scope, $field);
                if (!array_is_list($items)) throw new GitHubException('Danh sách lựa chọn ' . $field . ' không hợp lệ.', 502);
                if ($field === 'labels') {
                    $result['labels'] = array_map(LabelInput::normalize(...), $items);
                    $result['labelsReady'] = true;
                } elseif ($field === 'assignees') {
                    $result['assignees'] = array_values(array_filter(array_column($items, 'login'), 'is_string'));
                    $result['assigneesReady'] = true;
                } else {
                    $result['types'] = array_values(array_map(static fn ($item) => ['name' => $item['name'], 'description' => $item['description'] ?? ''],
                        array_filter($items, static fn ($item) => is_array($item) && is_string($item['name'] ?? null) && ($item['is_enabled'] ?? true) !== false)));
                    $result['typesSupported'] = true;
                }
            } catch (GitHubException $error) {
                if ($error->status === 401) throw $error;
                if ($field === 'types' && $error->status === 404) continue;
                $result['warnings'][] = 'Không tải được ' . $field . ': ' . $error->getMessage();
            }
        }
        return $result;
    }
}
