<?php

declare(strict_types=1);
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class ListCollaborators
{
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $members = []; $invitations = [];
        foreach ($this->repository->members($scope) as $user) {
            if (!is_array($user)) throw new GitHubException('GitHub trả về cộng tác viên không hợp lệ.', 502);
            $member = CollaboratorInput::member($user);
            $member['canRemove'] = $scope['canWrite'] && strcasecmp($member['login'], $scope['viewer']) !== 0 && strcasecmp($member['login'], $scope['metadata']['owner']['login'] ?? $scope['owner']) !== 0;
            $members[] = $member;
        }
        foreach ($this->repository->invitations($scope) as $invitation) {
            if (!is_int($invitation['id'] ?? null) || $invitation['id'] < 1) throw new GitHubException('GitHub trả về lời mời thiếu ID hợp lệ.', 502);
            $invitee = is_array($invitation['invitee'] ?? null) ? $invitation['invitee'] : [];
            $invitations[] = ['id' => $invitation['id'], 'login' => is_string($invitee['login'] ?? null) ? $invitee['login'] : '',
                'avatarUrl' => is_string($invitee['avatar_url'] ?? null) ? $invitee['avatar_url'] : '',
                'role' => is_string($invitation['permissions'] ?? null) ? $invitation['permissions'] : 'Unknown'];
        }
        return ['members' => $members, 'invitations' => $invitations, 'canManage' => $scope['canWrite'], 'archived' => !empty($scope['metadata']['archived'])];
    }
}
