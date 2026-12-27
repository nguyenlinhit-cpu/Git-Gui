<?php

declare(strict_types=1);
namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class DeleteLabel
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function run(string $owner, string $repo, string $name): array
    {
        LabelInput::name($name);
        $scope = $this->access->open($owner, $repo, true);
        $this->access->write($scope, 'labels/' . rawurlencode($name), 'DELETE');
        return ['name' => $name];
    }
}
