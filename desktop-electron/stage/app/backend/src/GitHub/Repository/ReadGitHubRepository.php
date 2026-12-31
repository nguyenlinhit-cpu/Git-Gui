<?php

declare(strict_types=1);

namespace App\GitHub\Repository;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\Git\GitRunner;
use App\GitHub\Repository\DataAccess\RepositoryGateway;

use App\GitHub\Repository\Browsing\ReadRepositoryFile;
use App\GitHub\Repository\Browsing\ReadRepositoryOverview;
use App\GitHub\Repository\Transfer\CloneRepositoryBranch;
use App\GitHub\Repository\Transfer\DownloadRepositoryArchive;

final class ReadGitHubRepository
{
    private readonly RepositoryGateway $gateway;

    public function __construct(
        ?GitHubApiClient $client = null,
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
    ) {
        $this->gateway = new RepositoryGateway($client, $store, $cli);
    }

    public function readOverview(string $owner, string $repo, ?string $ref = null, string $path = ''): array
    {
        return (new ReadRepositoryOverview($this->gateway))->run($owner, $repo, $ref, $path);
    }

    public function readFile(string $owner, string $repo, string $path, ?string $ref = null): array
    {
        return (new ReadRepositoryFile($this->gateway))->run($owner, $repo, $path, $ref);
    }

    public function downloadZip(string $owner, string $repo, ?string $ref = null): array
    {
        return (new DownloadRepositoryArchive($this->gateway))->run($owner, $repo, $ref);
    }

    public function cloneBranch(
        GitRunner $runner,
        string $owner,
        string $repo,
        ?string $ref,
        string $parentDir,
        ?string $remoteUrlOverride = null,
    ): array {
        return (new CloneRepositoryBranch($this->gateway))->run($runner, $owner, $repo, $ref, $parentDir, $remoteUrlOverride);
    }

    public static function buildBranchLabel(string $repo, string $branch): string
    {
        return RepositoryInput::buildBranchLabel($repo, $branch);
    }
}
