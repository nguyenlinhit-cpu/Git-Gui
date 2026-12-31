<?php

declare(strict_types=1);
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class CollaboratorRepository
{
    public function __construct(public readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function open(string $owner, string $repo, bool $write = false): array
    {
        $scope = $this->access->open($owner, $repo, $write);
        if (($scope['metadata']['permissions']['admin'] ?? false) !== true) throw new GitHubException('Cần quyền admin của repository để quản lý Collaborators.', 403);
        return $scope;
    }
    public function members(array $scope): array
    {
        $items = $this->access->all($scope, 'collaborators?affiliation=direct');
        foreach ($items as $item) if (!is_array($item) || !is_string($item['login'] ?? null) || $item['login'] === '') throw new GitHubException('GitHub trả về cộng tác viên thiếu username.', 502);
        return $items;
    }
    public function invitations(array $scope): array
    {
        $items = $this->access->all($scope, 'invitations');
        foreach ($items as $item) {
            if (!is_array($item) || !is_int($item['id'] ?? null) || $item['id'] < 1) throw new GitHubException('GitHub trả về lời mời thiếu ID hợp lệ.', 502);
            if (isset($item['invitee']) && !is_array($item['invitee'])) throw new GitHubException('GitHub trả về người nhận lời mời không hợp lệ.', 502);
        }
        return $items;
    }
}
