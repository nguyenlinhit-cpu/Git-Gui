<?php

declare(strict_types=1);
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class RemoveCollaborator
{
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}
    public function run(string $owner, string $repo, string $username): array
    {
        $login = CollaboratorInput::login($username);
        $scope = $this->repository->open($owner, $repo, true);
        CollaboratorInput::target($scope, $login);
        foreach ($this->repository->members($scope) as $member) if (is_string($member['login'] ?? null) && strcasecmp($member['login'], $login) === 0) {
            $this->repository->access->write($scope, 'collaborators/' . rawurlencode($member['login']), 'DELETE');
            return ['login' => $member['login']];
        }
        throw new GitHubException('Tài khoản không còn trong danh sách Collaborators. Hãy tải lại danh sách.', 404);
    }
}
