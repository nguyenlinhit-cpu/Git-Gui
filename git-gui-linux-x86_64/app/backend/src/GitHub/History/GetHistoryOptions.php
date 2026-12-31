<?php

declare(strict_types=1);
namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetHistoryOptions
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function run(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        $result = ['branches' => [], 'authors' => [], 'warnings' => []];
        foreach (['branches' => 'branches', 'authors' => 'contributors'] as $key => $endpoint) {
            try {
                $items = $this->access->all($scope, $endpoint);
                foreach ($items as $item) {
                    $name = $item[$key === 'branches' ? 'name' : 'login'] ?? null;
                    if (!is_string($name) || $name === '') throw new GitHubException('GitHub trả về lựa chọn lịch sử thiếu tên.', 502);
                    $result[$key][] = $name;
                }
            } catch (GitHubException $error) {
                if ($error->status === 401) throw $error;
                $result['warnings'][] = 'Không tải được ' . $key . ': ' . $error->getMessage();
            }
        }
        return $result;
    }
}
