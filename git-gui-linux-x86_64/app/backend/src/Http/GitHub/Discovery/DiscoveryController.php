<?php

declare(strict_types=1);

namespace App\Http\GitHub\Discovery;

use App\Http\EndpointController;
use App\Http\HttpException;

final class DiscoveryController extends EndpointController
{
    public const ROUTES = [
        '/api/github/discover' => 'githubDiscover',
        '/api/github/profile' => 'githubProfile',
    ];

    public function githubDiscover(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Discovery\SearchGitHub($this->context->githubDiscovery ?? new \App\GitHub\Discovery\DiscoveryRepository()))->run($this->context->request->query('q') ?? '');
    }

    public function githubProfile(): array
    {
        $this->context->request->requireMethod('GET');
        $page = $this->context->request->query('page') ?? '1';
        if (!ctype_digit($page) || strlen($page) > 5) throw new HttpException('Trang danh sách repo không hợp lệ.', 400);
        return (new \App\GitHub\Discovery\GetProfile($this->context->githubDiscovery ?? new \App\GitHub\Discovery\DiscoveryRepository()))->run($this->context->request->query('login') ?? '', (int) $page);
    }
}
