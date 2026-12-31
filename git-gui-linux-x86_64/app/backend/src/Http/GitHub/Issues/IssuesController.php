<?php

declare(strict_types=1);

namespace App\Http\GitHub\Issues;

use App\Http\EndpointController;
use App\Http\HttpException;

final class IssuesController extends EndpointController
{
    public const ROUTES = [
        '/api/github/issues' => 'githubIssues',
        '/api/github/issue' => 'githubIssue',
        '/api/github/issues/options' => 'githubIssueOptions',
        '/api/github/issues/create' => 'githubCreateIssue',
        '/api/github/issues/update' => 'githubUpdateIssue',
    ];

    private function issueRepository(): \App\GitHub\Issues\IssueRepository
    {
        return new \App\GitHub\Issues\IssueRepository($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    public function githubIssues(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Issues\ListIssues($this->issueRepository()))->run($this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '', $this->context->request->query('state') ?? 'open', $this->context->request->query('q') ?? '',
            $this->context->request->query('label') ?? '', $this->context->request->queryIntOrNull('page') ?? 1,
            ['author' => $this->context->request->query('author') ?? '', 'assignee' => $this->context->request->query('assignee') ?? '',
                'type' => $this->context->request->query('type') ?? '', 'sort' => $this->context->request->query('sort') ?? 'created-desc']);
    }

    public function githubIssue(): array
    {
        $this->context->request->requireMethod('GET');
        return ['issue' => (new \App\GitHub\Issues\GetIssue($this->issueRepository()))->run($this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '', $this->context->request->queryIntOrNull('number') ?? 0)];
    }

    public function githubIssueOptions(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Issues\GetIssueOptions($this->issueRepository()))->run($this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    public function githubCreateIssue(): array
    {
        $this->context->request->requireMethod('POST');
        return ['issue' => (new \App\GitHub\Issues\CreateIssue($this->issueRepository()))->run($this->context->request->bodyString('owner') ?? '',
            $this->context->request->bodyString('repo') ?? '', $this->context->request->json())];
    }

    public function githubUpdateIssue(): array
    {
        $this->context->request->requireMethod('POST');
        $number = $this->context->request->json()['number'] ?? null;
        if (!is_int($number) || $number < 1) throw new HttpException('Số issue phải là số nguyên dương.');
        return ['issue' => (new \App\GitHub\Issues\UpdateIssue($this->issueRepository()))->run($this->context->request->bodyString('owner') ?? '',
            $this->context->request->bodyString('repo') ?? '', $number, $this->context->request->json())];
    }
}
