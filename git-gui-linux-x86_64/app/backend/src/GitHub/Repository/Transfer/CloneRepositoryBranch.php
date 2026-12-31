<?php

declare(strict_types=1);

namespace App\GitHub\Repository\Transfer;

use App\GitHub\Repository\RepositoryInput;

use App\GitHub\GitHubException;
use App\Git\GitRunner;
use App\GitHub\Repository\DataAccess\RepositoryGateway;

final class CloneRepositoryBranch
{
    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    public function run(
        GitRunner $runner,
        string $owner,
        string $repo,
        ?string $ref,
        string $parentDir,
        ?string $remoteUrlOverride = null,
    ): array {
        $owner = RepositoryInput::validateSegment($owner, 'owner');
        $repo = RepositoryInput::validateSegment($repo, 'repo');
        $cleanRef = RepositoryInput::validateRef($ref);
        $token = $this->gateway->requireToken();

        if (!is_dir($parentDir)) {
            throw new GitHubException('Thư mục đích không tồn tại: ' . $parentDir, 400);
        }

        if ($cleanRef === null) {
            $repoData = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}");
            $cleanRef = is_string($repoData['default_branch'] ?? null) && trim($repoData['default_branch']) !== ''
                ? trim($repoData['default_branch'])
                : 'main';
        }

        $folderName = RepositoryInput::buildBranchLabel($repo, $cleanRef);
        $targetPath = rtrim($parentDir, '/\\') . DIRECTORY_SEPARATOR . $folderName;
        if (file_exists($targetPath)) {
            throw new GitHubException("Thư mục đích đã tồn tại: {$targetPath}", 409);
        }

        $cloneUrl = $remoteUrlOverride ?? "https://github.com/{$owner}/{$repo}.git";
        $realToken = $token === 'gh-cli' ? $this->gateway->cli->readAuthToken() : $token;
        $extraEnv = null;
        if ($realToken !== null && $realToken !== '' && str_starts_with($cloneUrl, 'https://github.com/')) {
            // Truyền header xác thực qua biến môi trường GIT_CONFIG_* chỉ trong lệnh này để không lưu token vào .git/config.
            $extraEnv = [
                'GIT_CONFIG_COUNT' => '1',
                'GIT_CONFIG_KEY_0' => 'http.https://github.com/.extraHeader',
                'GIT_CONFIG_VALUE_0' => 'AUTHORIZATION: basic ' . base64_encode('x-access-token:' . $realToken),
            ];
        }

        $result = $runner->run(
            ['clone', '--branch', $cleanRef, '--single-branch', '--', $cloneUrl, $targetPath],
            $parentDir,
            120,
            $extraEnv,
        );

        if (!$result->isSuccess()) {
            $detail = trim($result->stderr !== '' ? $result->stderr : $result->stdout);
            // Che dấu token (nếu lỡ xuất hiện trong thông báo lỗi của git) trước khi hiển thị ra giao diện.
            if ($realToken !== null && $realToken !== '') {
                $detail = str_replace($realToken, '***', $detail);
            }
            throw new GitHubException(
                'Không thể clone nhánh ' . $cleanRef . ($detail !== '' ? ': ' . $detail : '.'),
                502,
            );
        }

        return [
            'path' => realpath($targetPath) ?: $targetPath,
            'folderName' => $folderName,
            'branch' => $cleanRef,
            'repository' => "{$owner}/{$repo}",
        ];
    }
}
