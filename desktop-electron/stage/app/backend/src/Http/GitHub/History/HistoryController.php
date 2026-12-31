<?php

declare(strict_types=1);

namespace App\Http\GitHub\History;

use App\Http\EndpointController;

final class HistoryController extends EndpointController
{
    public const ROUTES = [
        '/api/github/history-options' => 'githubHistoryOptions',
        '/api/github/commit' => 'githubCommit',
        '/api/github/commit-checks' => 'githubCommitChecks',
        '/api/github/commits' => 'githubCommits',
    ];

    public function githubCommits(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\History\ListCommits($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', $this->context->request->query('ref') ?? '',
            $this->context->request->query('path') ?? '', $this->context->request->queryIntOrNull('page') ?? 1,
            ['author' => $this->context->request->query('author') ?? '', 'since' => $this->context->request->query('since') ?? '', 'until' => $this->context->request->query('until') ?? '']);
    }

    public function githubHistoryOptions(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\History\GetHistoryOptions($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    public function githubCommit(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\History\GetCommit($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', $this->context->request->query('sha') ?? '', $this->context->request->queryIntOrNull('page') ?? 1);
    }

    public function githubCommitChecks(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\History\GetCommitChecks($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', $this->context->request->query('sha') ?? '');
    }
}
