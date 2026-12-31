<?php

declare(strict_types=1);
namespace App\GitHub\Labels;
use App\GitHub\Repository\RepositoryAccess;

final class ListLabels
{
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}
    public function run(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        return ['labels' => array_map(LabelInput::normalize(...), $this->access->all($scope, 'labels')), 'canWrite' => $scope['canWrite']];
    }
}
