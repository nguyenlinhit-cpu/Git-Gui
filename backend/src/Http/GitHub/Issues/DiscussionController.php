<?php

declare(strict_types=1);

namespace App\Http\GitHub\Issues;

use App\Http\EndpointController;
use App\Http\HttpException;

final class DiscussionController extends EndpointController
{
    public const ROUTES = [
        '/api/github/issues/activity' => 'githubIssueActivity',
        '/api/github/issues/comment' => 'githubCreateIssueComment',
        '/api/github/issues/preview' => 'githubIssuePreview',
    ];

    private function issueRepository(): \App\GitHub\Issues\IssueRepository
    {
        return new \App\GitHub\Issues\IssueRepository($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    public function githubIssueActivity(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Issues\Discussion\GetIssueActivity($this->issueRepository()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '',
            $this->context->request->queryIntOrNull('number') ?? 0, $this->context->request->queryIntOrNull('page') ?? 1);
    }

    public function githubCreateIssueComment(): array
    {
        $this->context->request->requireMethod('POST');
        $number = $this->context->request->json()['number'] ?? null;
        if (!is_int($number) || $number < 1) throw new HttpException('Số issue phải là số nguyên dương.');
        return ['comment' => (new \App\GitHub\Issues\Discussion\CreateIssueComment($this->issueRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '',
            $number, $this->context->request->bodyString('body') ?? '')];
    }

    public function githubIssuePreview(): array
    {
        $this->context->request->requireMethod('POST');
        return ['html' => (new \App\GitHub\Issues\PreviewMarkdown($this->issueRepository()))->run($this->context->request->bodyString('owner') ?? '',
            $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('text') ?? '')];
    }
}
