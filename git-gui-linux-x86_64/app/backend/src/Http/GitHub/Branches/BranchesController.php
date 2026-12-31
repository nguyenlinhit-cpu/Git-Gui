<?php

declare(strict_types=1);

namespace App\Http\GitHub\Branches;

use App\Http\EndpointController;

final class BranchesController extends EndpointController
{
    public const ROUTES = [
        '/api/github/branches' => 'githubBranches',
        '/api/github/branches/create' => 'githubCreateBranch',
        '/api/github/branches/merge' => 'githubMergeBranches',
        '/api/github/branches/rename' => 'githubRenameBranch',
        '/api/github/branches/delete' => 'githubDeleteBranch',
        '/api/github/branches/default' => 'githubSetDefaultBranch',
    ];

    public function githubBranches(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Branches\ListBranches($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    public function githubCreateBranch(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\CreateBranch($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '',
            $this->context->request->bodyString('name') ?? '', $this->context->request->bodyString('source') ?? '')];
    }

    public function githubMergeBranches(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\MergeBranches($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '',
            $this->context->request->bodyString('source') ?? '', $this->context->request->bodyString('target') ?? '')];
    }

    public function githubRenameBranch(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\RenameBranch($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '',
            $this->context->request->bodyString('name') ?? '', $this->context->request->bodyString('newName') ?? '')];
    }

    public function githubDeleteBranch(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\DeleteBranch($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('name') ?? '')];
    }

    public function githubSetDefaultBranch(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\SetDefaultBranch($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('name') ?? '')];
    }
}
