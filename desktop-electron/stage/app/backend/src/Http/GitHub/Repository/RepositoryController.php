<?php

declare(strict_types=1);

namespace App\Http\GitHub\Repository;

use App\GitHub\Repository\ReadGitHubRepository;
use App\Http\EndpointController;

final class RepositoryController extends EndpointController
{
    public const ROUTES = [
        '/api/github/repo' => 'githubRepo',
        '/api/github/file' => 'githubFile',
    ];

    public function githubRepo(): array
    {
        $this->context->request->requireMethod('GET');
        $reader = $this->context->githubRepoReader ?? new ReadGitHubRepository();

        return $reader->readOverview(
            $this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '',
            $this->context->request->query('ref'),
            $this->context->request->query('path') ?? '',
        );
    }

    public function githubFile(): array
    {
        $this->context->request->requireMethod('GET');
        $reader = $this->context->githubRepoReader ?? new ReadGitHubRepository();

        return ['file' => $reader->readFile(
            $this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '',
            $this->context->request->query('path') ?? '',
            $this->context->request->query('ref'),
        )];
    }
}
