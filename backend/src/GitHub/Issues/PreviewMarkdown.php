<?php

declare(strict_types=1);
namespace App\GitHub\Issues;
use App\GitHub\Labels\LabelInput;
final class PreviewMarkdown
{
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}
    public function run(string $owner, string $repo, string $text): string
    {
        LabelInput::text($text, 65536);
        $scope = $this->repository->open($owner, $repo);
        return $this->repository->access->markdown($scope, $text);
    }
}
