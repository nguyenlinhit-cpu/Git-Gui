<?php

declare(strict_types=1);
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class AddCollaborator
{
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}
    public function run(string $owner, string $repo, string $username): array
    {
        $login = CollaboratorInput::login($username);
        $scope = $this->repository->open($owner, $repo, true);
        CollaboratorInput::target($scope, $login);
        foreach ($this->repository->members($scope) as $member) if (is_string($member['login'] ?? null) && strcasecmp($member['login'], $login) === 0) throw new GitHubException('Tài khoản này đã có trong danh sách Collaborators. Không thay đổi quyền hiện tại.', 409);
        foreach ($this->repository->invitations($scope) as $invitation) if (is_string($invitation['invitee']['login'] ?? null) && strcasecmp($invitation['invitee']['login'], $login) === 0) throw new GitHubException('Tài khoản này đang có lời mời chờ chấp nhận.', 409);
        $result = $this->repository->access->write($scope, 'collaborators/' . rawurlencode($login), 'PUT', ['permission' => 'push']);
        if ($result['status'] === 204) return ['login' => $login, 'state' => 'active'];
        $data = $result['data'];
        if ($result['status'] !== 201 || !is_int($data['id'] ?? null) || $data['id'] < 1 || !is_string($data['invitee']['login'] ?? null) || strcasecmp($data['invitee']['login'], $login) !== 0) {
            throw new GitHubException('GitHub đã nhận yêu cầu nhưng phản hồi lời mời không hợp lệ. Hãy tải lại danh sách trước khi thử lại.', 502);
        }
        return ['login' => $data['invitee']['login'], 'state' => 'pending'];
    }
}
