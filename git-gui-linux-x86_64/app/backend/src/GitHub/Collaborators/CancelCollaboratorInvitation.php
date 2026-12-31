<?php

declare(strict_types=1);
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class CancelCollaboratorInvitation
{
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}
    public function run(string $owner, string $repo, int $id): array
    {
        if ($id < 1) throw new GitHubException('ID lời mời không hợp lệ.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        foreach ($this->repository->invitations($scope) as $invitation) if (($invitation['id'] ?? null) === $id) {
            $this->repository->access->write($scope, 'invitations/' . $id, 'DELETE');
            return ['id' => $id];
        }
        throw new GitHubException('Lời mời không còn hiệu lực trong repository này. Hãy tải lại danh sách.', 409);
    }
}
