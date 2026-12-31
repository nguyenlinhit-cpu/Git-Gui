<?php

declare(strict_types=1);

namespace App\Http;

abstract class EndpointController
{
    public function __construct(protected readonly ApiContext $context)
    {
    }
}
