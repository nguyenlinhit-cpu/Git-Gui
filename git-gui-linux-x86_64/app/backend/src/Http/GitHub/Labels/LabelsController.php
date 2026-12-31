<?php

declare(strict_types=1);

namespace App\Http\GitHub\Labels;

use App\Http\EndpointController;

final class LabelsController extends EndpointController
{
    public const ROUTES = [
        '/api/github/labels' => 'githubLabels',
        '/api/github/labels/create' => 'githubCreateLabel',
        '/api/github/labels/update' => 'githubUpdateLabel',
        '/api/github/labels/delete' => 'githubDeleteLabel',
    ];

    public function githubLabels(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Labels\ListLabels($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    public function githubCreateLabel(): array
    {
        $this->context->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\CreateLabel($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('name') ?? '',
            $this->context->request->bodyString('color') ?? '', $this->context->request->bodyString('description') ?? '')];
    }

    public function githubUpdateLabel(): array
    {
        $this->context->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\UpdateLabel($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('original') ?? '',
            $this->context->request->bodyString('name') ?? '', $this->context->request->bodyString('color') ?? '', $this->context->request->bodyString('description') ?? '', $this->context->request->bodyBool('archived'))];
    }

    public function githubDeleteLabel(): array
    {
        $this->context->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\DeleteLabel($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('name') ?? '')];
    }
}
