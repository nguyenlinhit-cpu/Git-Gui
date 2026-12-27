<?php

declare(strict_types=1);
namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class UpdateLabel
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function run(string $owner, string $repo, string $original, string $name, string $color, string $description, bool $archived): array
    {
        LabelInput::name($original);
        $payload = LabelInput::payload($name, $color, $description);
        $payload['new_name'] = $payload['name'];
        unset($payload['name']);
        $payload['archived'] = $archived;
        $scope = $this->access->open($owner, $repo, true);
        return LabelInput::normalize($this->access->write($scope, 'labels/' . rawurlencode($original), 'PATCH', $payload)['data']);
    }
}
