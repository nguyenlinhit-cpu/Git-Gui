<?php

declare(strict_types=1);

namespace App\Http\GitHub\Push;

use App\Http\EndpointController;

final class PushController extends EndpointController
{
    public const ROUTES = [
        '/api/github/push-status' => 'githubPushStatus',
        '/api/github/push-preview' => 'githubPushPreview',
        '/api/github/push' => 'githubPush',
    ];

    public function githubPushStatus(): array
    {
        $this->context->request->requireMethod('GET');
        $repository = $this->context->repository();
        $target = (new \App\GitHub\Push\ResolveGitHubPushTarget())->run($repository, $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', false);
        return ['preview' => (new \App\Git\Push\ReadPushPreview($repository))->run($target['url'], $target['remote'], $this->context->request->query('branch'), selection: true)];
    }

    public function githubPushPreview(): array
    {
        $this->context->request->requireMethod('POST');
        $repository = $this->context->repository();
        $target = (new \App\GitHub\Push\ResolveGitHubPushTarget())->run($repository, $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', true);
        return ['preview' => (new \App\Git\Push\ReadPushPreview($repository))->run($target['url'], $target['remote'], $this->context->request->bodyString('branch'), true, $target['env'], true)];
    }

    public function githubPush(): array
    {
        $this->context->request->requireMethod('POST');
        $repository = $this->context->repository();
        $target = (new \App\GitHub\Push\ResolveGitHubPushTarget())->run($repository, $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', true);
        // Nếu người dùng gửi danh sách 'files' thì chuyển sang chế độ chỉ đẩy các tệp được chọn.
        if (array_key_exists('files', $this->context->request->json())) {
            return ['push' => (new \App\Git\Push\PushSelectedFiles($repository))->run($target['url'], $target['remote'],
                $this->context->request->bodyString('branch') ?? '', $this->context->request->bodyString('head') ?? '', $this->context->request->bodyString('target') ?? '',
                $this->context->request->bodyStringList('files'), $this->context->request->bodyString('message') ?? '', $target['env'])];
        }
        return ['push' => (new \App\Git\Push\PushCommits($repository))->run($target['url'], $target['remote'],
            $this->context->request->bodyString('branch') ?? '', $this->context->request->bodyString('head') ?? '', $this->context->request->bodyString('target') ?? '', $target['env'], $this->context->request->bodyString('message'))];
    }
}
