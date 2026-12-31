<?php

declare(strict_types=1);

namespace App\Http\GitHub\Forks;

use App\Http\EndpointController;
use App\Http\HttpException;

final class ForksController extends EndpointController
{
    public const ROUTES = [
        '/api/github/fork-options' => 'githubForkOptions',
        '/api/github/forks/create' => 'githubCreateFork',
        '/api/github/forks/status' => 'githubForkStatus',
    ];

    public function githubForkOptions(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Forks\GetForkOptions($this->context->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run($this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    public function githubCreateFork(): array
    {
        $this->context->request->requireMethod('POST');
        return (new \App\GitHub\Forks\CreateFork($this->context->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('destination') ?? '',
            $this->context->request->bodyString('name') ?? '', $this->context->request->bodyString('description') ?? '', $this->context->request->bodyBool('defaultBranchOnly'));
    }

    public function githubForkStatus(): array
    {
        $this->context->request->requireMethod('GET');
        $id = $this->context->request->query('id') ?? '';
        if (!ctype_digit($id) || strlen($id) > 15) throw new HttpException('ID fork không hợp lệ.', 400);
        return (new \App\GitHub\Forks\GetForkStatus($this->context->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', $this->context->request->query('destination') ?? '', $this->context->request->query('name') ?? '', (int) $id);
    }
}
