<?php

declare(strict_types=1);

namespace App\Http\GitHub;

use App\Git\Identity\ConfigureGitIdentity;
use App\Http\EndpointController;

final class AuthController extends EndpointController
{
    public const ROUTES = [
        '/api/github/status' => 'githubStatus',
        '/api/github/login' => 'githubLogin',
        '/api/github/logout' => 'githubLogout',
        '/api/github/device/start' => 'githubDeviceStart',
        '/api/github/device/poll' => 'githubDevicePoll',
        '/api/github/device/cancel' => 'githubDeviceCancel',
    ];

    public function githubStatus(): array
    {
        $this->context->request->requireMethod('GET');

        return ['github' => $this->context->githubAuth()->status()];
    }

    public function githubLogin(): array
    {
        $this->context->request->requireMethod('POST');
        $token = $this->context->request->bodyString('token') ?? '';
        $syncIdentity = $this->context->request->bodyBool('syncIdentity');
        $identity = $syncIdentity ? new ConfigureGitIdentity($this->context->runner) : null;

        return ['github' => $this->context->githubAuth()->login($token, $syncIdentity, $identity)];
    }

    public function githubLogout(): array
    {
        $this->context->request->requireMethod('POST');

        return ['github' => $this->context->githubAuth()->logout()];
    }

    public function githubDeviceStart(): array
    {
        $this->context->request->requireMethod('POST');
        $clientId = $this->context->request->bodyString('clientId');
        $syncIdentity = $this->context->request->bodyBool('syncIdentity');

        return ['device' => $this->context->githubAuth()->startDeviceLogin($clientId, $syncIdentity)];
    }

    public function githubDevicePoll(): array
    {
        $this->context->request->requireMethod('POST');

        return $this->context->githubAuth()->pollDeviceLogin(new ConfigureGitIdentity($this->context->runner));
    }

    public function githubDeviceCancel(): array
    {
        $this->context->request->requireMethod('POST');

        return $this->context->githubAuth()->cancelDeviceLogin();
    }
}
