<?php

declare(strict_types=1);

namespace App\GitHub\Repository\Transfer;

use App\GitHub\Repository\RepositoryInput;

use App\GitHub\Repository\DataAccess\RepositoryGateway;

final class DownloadRepositoryArchive
{
    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    public function run(string $owner, string $repo, ?string $ref = null): array
    {
        $owner = RepositoryInput::validateSegment($owner, 'owner');
        $repo = RepositoryInput::validateSegment($repo, 'repo');
        $cleanRef = RepositoryInput::validateRef($ref);
        $token = $this->gateway->requireToken();

        if ($cleanRef === null) {
            $repoData = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}");
            $cleanRef = is_string($repoData['default_branch'] ?? null) && trim($repoData['default_branch']) !== ''
                ? trim($repoData['default_branch'])
                : 'main';
        }

        $endpoint = "repos/{$owner}/{$repo}/zipball/" . RepositoryInput::encodeRepoPath($cleanRef);
        if ($token === 'gh-cli') {
            // Ưu tiên lấy token thực của gh để tải bằng HTTP client (theo 302 ổn định hơn), không được mới dùng `gh api` raw.
            $realToken = $this->gateway->cli->readAuthToken();
            $body = $realToken !== null
                ? $this->gateway->client->downloadBinary($realToken, $endpoint)
                : $this->gateway->cli->apiGetRaw($endpoint);
        } else {
            $body = $this->gateway->client->downloadBinary($token, $endpoint);
        }

        return [
            'filename' => RepositoryInput::buildBranchLabel($repo, $cleanRef) . '.zip',
            'contentType' => 'application/zip',
            'body' => $body,
        ];
    }
}
