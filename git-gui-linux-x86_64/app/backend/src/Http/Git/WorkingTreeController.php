<?php

declare(strict_types=1);

namespace App\Http\Git;

use App\Git\Commit\CreateCommit;
use App\Git\WorkingTree\ReadWorkingTreeStatus;
use App\Git\WorkingTree\StageChanges;
use App\Http\EndpointController;

final class WorkingTreeController extends EndpointController
{
    public const ROUTES = [
        '/api/status' => 'status',
        '/api/add' => 'add',
        '/api/commit' => 'commit',
    ];

    public function status(): array
    {
        $this->context->request->requireMethod('GET');

        return ['status' => (new ReadWorkingTreeStatus($this->context->repository()))->run()->toArray()];
    }

    public function add(): array
    {
        $this->context->request->requireMethod('POST');

        return ['add' => (new StageChanges($this->context->repository()))->run(
            $this->context->request->bodyStringList('paths'),
            $this->context->request->bodyBool('all'),
            $this->context->request->bodyBool('update'),
        )];
    }

    public function commit(): array
    {
        $this->context->request->requireMethod('POST');

        return ['commit' => (new CreateCommit($this->context->repository()))->run(
            $this->context->request->bodyString('message') ?? '',
            $this->context->request->bodyBool('amend'),
            $this->context->request->bodyBool('allowEmpty'),
            $this->context->request->bodyBool('all'),
        )->toArray()];
    }
}
