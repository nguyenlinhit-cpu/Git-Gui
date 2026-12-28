<?php

declare(strict_types=1);
namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class CreateLabel
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function run(string $owner, string $repo, string $name, string $color, string $description): array
    {
        $payload = LabelInput::payload($name, $color, $description);
        $scope = $this->access->open($owner, $repo, true);
        return LabelInput::normalize($this->access->write($scope, 'labels', 'POST', $payload)['data']);
    }
}
