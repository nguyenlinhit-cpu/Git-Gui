<?php

declare(strict_types=1);

namespace App\Http\Git;

use App\Git\Identity\ConfigureGitIdentity;
use App\Git\Setup\InitializeRepository;
use App\Machine\Directories\DirectoryException;
use App\Http\EndpointController;
use App\Http\HttpException;

final class EnvironmentController extends EndpointController
{
    public const ROUTES = [
        '/api/check' => 'check',
        '/api/init' => 'init',
        '/api/identity' => 'identity',
    ];

    public function check(): array
    {
        $this->context->request->requireMethod('GET');
        $info = [
            'gitPath' => $this->context->locator->locate(),
            'version' => $this->context->locator->version(),
            'allowedRoots' => $this->context->guard->roots(),
        ];

        try {
            $cwd = $this->context->directory();
        } catch (DirectoryException $ex) {
            // Git vẫn dùng được, chỉ thư mục được chọn là không hợp lệ nên đính kèm $info vào lỗi trả về.
            throw new HttpException($ex->getMessage(), 400, $info);
        }

        return ['cwd' => $cwd, 'isRepository' => $this->context->runner->isRepository($cwd)] + $info;
    }

    public function init(): array
    {
        $this->context->request->requireMethod('POST');
        $dir = $this->context->directory();
        $branch = $this->context->request->bodyString('initialBranch') ?? 'main';
        $command = new InitializeRepository($this->context->runner);

        if (!$this->context->request->bodyBool('addAll')) {
            return ['init' => ['path' => $command->run($dir, $branch)->path]];
        }

        $result = $command->runWithAddAll($dir, $branch);
        $error = $result['addError'];

        return [
            'init' => ['path' => $result['repository']->path],
            'add' => $error === null
                ? ['staged' => $result['staged']]
                : ['error' => $error->getMessage(), 'stderr' => $error->stderr !== '' ? $error->stderr : null],
        ];
    }

    public function identity(): array
    {
        $this->context->request->requireMethod('GET', 'POST');
        $identity = new ConfigureGitIdentity($this->context->runner);

        if ($this->context->request->method() === 'POST') {
            return ['identity' => $identity->setGlobal(
                $this->context->request->bodyString('name') ?? '',
                $this->context->request->bodyString('email') ?? '',
            )];
        }

        $cwd = $this->context->request->query('cwd');

        return ['identity' => $identity->get($cwd === null ? null : $this->context->guard->resolve($cwd))];
    }
}
