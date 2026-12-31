<?php

declare(strict_types=1);

namespace App\Http\GitHub\Repositories;

use App\GitHub\Repository\ListGitHubRepositories;
use App\Http\EndpointController;

final class RepositoriesController extends EndpointController
{
    public const ROUTES = [
        '/api/github/repos' => 'githubRepos',
        '/api/github/create' => 'githubCreate',
        '/api/github/repo-options' => 'githubRepoOptions',
    ];

    public function githubRepos(): array
    {
        $this->context->request->requireMethod('GET');
        $service = $this->context->githubRepos ?? new ListGitHubRepositories();

        return ['repos' => $service->run()];
    }

    public function githubCreate(): array
    {
        $this->context->request->requireMethod('POST');
        return ['repository' => ($this->context->githubRepoCreator ?? new \App\GitHub\Repository\CreateGitHubRepository())->run(
            $this->context->request->bodyString('name') ?? '',
            $this->context->request->bodyString('description') ?? '',
            $this->context->request->bodyBool('private'),
            $this->context->request->bodyBool('readme'),
            $this->context->request->bodyString('gitignore') ?? '',
            $this->context->request->bodyString('license') ?? '',
            $this->context->request->bodyString('hash') ?? 'sha1',
        )];
    }

    public function githubRepoOptions(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Repository\GetGitHubRepositoryOptions())->run();
    }
}
