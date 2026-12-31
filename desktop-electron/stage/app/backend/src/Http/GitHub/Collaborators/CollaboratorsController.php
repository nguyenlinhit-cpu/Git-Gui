<?php

declare(strict_types=1);

namespace App\Http\GitHub\Collaborators;

use App\Http\EndpointController;
use App\Http\HttpException;

final class CollaboratorsController extends EndpointController
{
    public const ROUTES = [
        '/api/github/collaborators' => 'githubCollaborators',
        '/api/github/collaborators/add' => 'githubAddCollaborator',
        '/api/github/collaborators/remove' => 'githubRemoveCollaborator',
        '/api/github/collaborators/invitations/cancel' => 'githubCancelCollaboratorInvitation',
    ];

    private function collaboratorRepository(): \App\GitHub\Collaborators\CollaboratorRepository
    {
        return new \App\GitHub\Collaborators\CollaboratorRepository($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    public function githubCollaborators(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Collaborators\ListCollaborators($this->collaboratorRepository()))->run($this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    public function githubAddCollaborator(): array
    {
        $this->context->request->requireMethod('POST');
        return ['collaborator' => (new \App\GitHub\Collaborators\AddCollaborator($this->collaboratorRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('username') ?? '')];
    }

    public function githubRemoveCollaborator(): array
    {
        $this->context->request->requireMethod('POST');
        return (new \App\GitHub\Collaborators\RemoveCollaborator($this->collaboratorRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('username') ?? '');
    }

    public function githubCancelCollaboratorInvitation(): array
    {
        $this->context->request->requireMethod('POST');
        $id = $this->context->request->json()['id'] ?? null;
        if (!is_int($id) || $id < 1) throw new HttpException('ID lời mời phải là số nguyên dương.');
        return (new \App\GitHub\Collaborators\CancelCollaboratorInvitation($this->collaboratorRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $id);
    }
}
