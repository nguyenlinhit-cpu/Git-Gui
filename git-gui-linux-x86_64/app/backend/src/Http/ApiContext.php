<?php

declare(strict_types=1);

namespace App\Http;

use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\GitHub\Auth\AuthenticateGitHub;
use App\GitHub\Repository\ListGitHubRepositories;
use App\GitHub\Repository\ReadGitHubRepository;
use App\Machine\Directories\PathGuard;

final class ApiContext
{
    public function __construct(
        public readonly Request $request,
        public readonly PathGuard $guard,
        public readonly GitLocator $locator,
        public readonly GitRunner $runner,
        public readonly string $defaultCwd,
        public readonly ?AuthenticateGitHub $github = null,
        public readonly ?ListGitHubRepositories $githubRepos = null,
        public readonly ?ReadGitHubRepository $githubRepoReader = null,
        public readonly ?\App\GitHub\Repository\CreateGitHubRepository $githubRepoCreator = null,
        public readonly ?\App\GitHub\Branches\BranchRepository $githubBranchRepository = null,
        public readonly ?\App\GitHub\Repository\RepositoryAccess $githubRepositoryAccess = null,
        public readonly ?\App\GitHub\Discovery\DiscoveryRepository $githubDiscovery = null,
        public readonly ?\App\GitHub\Forks\ForkRepository $githubForks = null,
    ) {
    }

    public function githubAuth(): AuthenticateGitHub
    {
        return $this->github ?? new AuthenticateGitHub();
    }

    public function directory(): string
    {
        return $this->guard->resolve($this->request->cwd() ?? $this->defaultCwd);
    }

    public function repository(): GitRepository
    {
        return new GitRepository($this->runner, $this->directory());
    }
}
