<?php
/**
 * Làm gì: Gom thông tin kho, nhánh, tệp và phần giới thiệu cho trang xem kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
 * - backend/src/GitHub/Repository/DataAccess/ReadOverviewData.php: đọc danh sách tệp, nhánh và các thông tin phụ cho trang xem kho GitHub.
 * - backend/src/GitHub/Repository/DataAccess/ReadLanguageStatistics.php: tính tỷ lệ ngôn ngữ của kho GitHub, theo đúng nhánh người dùng đang xem.
 * - backend/src/GitHub/Repository/Browsing/ReadRepositoryFile.php: đọc một tệp GitHub và ngăn hiển thị tệp quá lớn hoặc nội dung không phải văn bản.
 * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
 */


declare(strict_types=1);

namespace App\GitHub\Repository\Browsing;

use App\GitHub\Repository\RepositoryInput;

use App\GitHub\GitHubException;
use App\GitHub\Repository\DataAccess\RepositoryGateway;
use App\GitHub\Repository\DataAccess\ReadOverviewData;
use App\GitHub\Repository\DataAccess\ReadLanguageStatistics;

final class ReadRepositoryOverview
{
    private const MAX_README_BYTES = 131_072;

    /**
     * Làm gì: Chuẩn bị nơi đọc GitHub và giữ thông tin đăng nhập cần.
     */
    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    /**
     * Làm gì: Gom thông tin cần hiển thị khi mở một kho GitHub.
     * Cách làm:
     * 1. Kiểm tra kho, nhánh, đường dẫn và quyền đăng nhập.
     * 2. Đọc danh sách tệp, bản lưu gần nhất, nhánh và các thông tin bên cạnh.
     * 3. Tính tỷ lệ ngôn ngữ, lấy bài giới thiệu ở thư mục gốc và gom quyền thao tác của người xem.
     * Dùng đến:
     * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
     * - backend/src/GitHub/Repository/DataAccess/ReadOverviewData.php: đọc danh sách tệp, nhánh và các thông tin phụ cho trang xem kho GitHub.
     * - backend/src/GitHub/Repository/DataAccess/ReadLanguageStatistics.php: tính tỷ lệ ngôn ngữ của kho GitHub, theo đúng nhánh người dùng đang xem.
     * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
     */
    public function run(string $owner, string $repo, ?string $ref = null, string $path = ''): array
    {
        $owner = RepositoryInput::validateSegment($owner, 'owner');
        $repo = RepositoryInput::validateSegment($repo, 'repo');
        $cleanRef = RepositoryInput::validateRef($ref);
        $cleanPath = RepositoryInput::validatePath($path);
        $token = $this->gateway->requireToken();

        $metadata = new ReadOverviewData($this->gateway);
        $repoData = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}");
        $defaultBranch = is_string($repoData['default_branch'] ?? null) && trim($repoData['default_branch']) !== ''
            ? trim($repoData['default_branch'])
            : 'main';
        $activeBranch = $cleanRef ?? $defaultBranch;

        $entries = $metadata->fetchEntries($token, $owner, $repo, $activeBranch, $cleanPath);
        $latestCommit = $metadata->fetchLatestCommit($token, $owner, $repo, $activeBranch, $cleanPath);

        // Các khối sidebar/metadata chỉ cần tải đủ (best-effort để repo rỗng không bị lỗi)
        $branchInfo = $metadata->fetchBranches($token, $owner, $repo, $activeBranch);
        $branches = $branchInfo['names'];
        // Tìm SHA của nhánh đang xem để tra Git Tree chính xác khi tính ngôn ngữ cho nhánh không phải mặc định.
        $branchSha = $branchInfo['shas'][$activeBranch]
            ?? ($cleanPath === '' && is_array($latestCommit) && $latestCommit['sha'] !== '' ? $latestCommit['sha'] : null);
        $tagsCount = $metadata->fetchTagsCount($token, $owner, $repo);
        $contributors = $metadata->fetchContributors($token, $owner, $repo);
        $languages = (new ReadLanguageStatistics($this->gateway))->run(
            $token,
            $owner,
            $repo,
            $activeBranch,
            $defaultBranch,
            $branchSha,
        );
        // Chỉ tải README khi người dùng đang đứng ở thư mục gốc của repository.
        $readme = $cleanPath === '' ? $this->fetchReadme($token, $owner, $repo, $activeBranch, $entries) : null;

        $ownerInfo = is_array($repoData['owner'] ?? null) ? $repoData['owner'] : [];
        $licenseInfo = is_array($repoData['license'] ?? null) ? $repoData['license'] : [];
        $viewer = $this->gateway->store->loadPublic()['user']['login'] ?? '';
        $isOwner = $viewer !== '' && strcasecmp($viewer, is_string($ownerInfo['login'] ?? null) ? $ownerInfo['login'] : $owner) === 0;

        return [
            'repository' => [
                'isOwner' => $isOwner,
                'canPush' => (($repoData['permissions']['push'] ?? false) === true || ($repoData['permissions']['admin'] ?? false) === true)
                    && empty($repoData['archived']) && empty($repoData['disabled']),
                'canFork' => !$isOwner && empty($repoData['disabled']) && (empty($repoData['private']) || ($repoData['allow_forking'] ?? null) !== false),
                'owner' => is_string($ownerInfo['login'] ?? null) && $ownerInfo['login'] !== '' ? $ownerInfo['login'] : $owner,
                'ownerAvatar' => is_string($ownerInfo['avatar_url'] ?? null) ? $ownerInfo['avatar_url'] : '',
                'name' => is_string($repoData['name'] ?? null) && $repoData['name'] !== '' ? $repoData['name'] : $repo,
                'fullName' => is_string($repoData['full_name'] ?? null) && $repoData['full_name'] !== '' ? $repoData['full_name'] : "{$owner}/{$repo}",
                'description' => is_string($repoData['description'] ?? null) && trim($repoData['description']) !== '' ? trim($repoData['description']) : null,
                'private' => !empty($repoData['private']),
                'defaultBranch' => $defaultBranch,
                'license' => is_string($licenseInfo['name'] ?? null) && $licenseInfo['name'] !== '' && $licenseInfo['name'] !== 'Other'
                    ? $licenseInfo['name']
                    : (is_string($licenseInfo['spdx_id'] ?? null) && $licenseInfo['spdx_id'] !== '' && $licenseInfo['spdx_id'] !== 'NOASSERTION' ? $licenseInfo['spdx_id'] : null),
                'stars' => isset($repoData['stargazers_count']) && is_numeric($repoData['stargazers_count']) ? (int) $repoData['stargazers_count'] : 0,
                'watchers' => isset($repoData['subscribers_count']) && is_numeric($repoData['subscribers_count'])
                    ? (int) $repoData['subscribers_count']
                    : (isset($repoData['watchers_count']) && is_numeric($repoData['watchers_count']) ? (int) $repoData['watchers_count'] : 0),
                'forks' => isset($repoData['forks_count']) && is_numeric($repoData['forks_count']) ? (int) $repoData['forks_count'] : 0,
                'htmlUrl' => is_string($repoData['html_url'] ?? null) ? $repoData['html_url'] : "https://github.com/{$owner}/{$repo}",
                'cloneUrl' => is_string($repoData['clone_url'] ?? null) ? $repoData['clone_url'] : "https://github.com/{$owner}/{$repo}.git",
            ],
            'branch' => $activeBranch,
            'path' => $cleanPath,
            'branches' => $branches,
            'tagsCount' => $tagsCount,
            'latestCommit' => $latestCommit,
            'entries' => $entries,
            'contributors' => $contributors,
            'languages' => $languages,
            'readme' => $readme,
        ];
    }

    /**
     * Làm gì: Tìm và đọc bài giới thiệu ở thư mục gốc của kho GitHub.
     * Cách làm:
     * 1. Tìm tệp README đủ nhỏ trong danh sách tệp đang có.
     * 2. Đọc tệp và bỏ qua nếu không đọc được hoặc không phải văn bản.
     * 3. Lấy tên và nội dung bài giới thiệu để hiển thị.
     * Dùng đến:
     * - backend/src/GitHub/Repository/Browsing/ReadRepositoryFile.php: đọc một tệp GitHub và ngăn hiển thị tệp quá lớn hoặc nội dung không phải văn bản.
     */
    private function fetchReadme(string $token, string $owner, string $repo, string $branch, array $entries): ?array
    {
        $readmeEntry = null;
        foreach ($entries as $entry) {
            if ($entry['type'] === 'file' && preg_match('/^readme(\.md|\.txt)?$/i', $entry['name']) === 1) {
                $readmeEntry = $entry;
                break;
            }
        }
        if ($readmeEntry === null || $readmeEntry['size'] > self::MAX_README_BYTES) {
            return null;
        }

        try {
            $file = (new ReadRepositoryFile($this->gateway))->run($owner, $repo, $readmeEntry['path'], $branch);
        } catch (GitHubException) {
            return null;
        }
        if ($file['isBinary'] || trim($file['content']) === '') {
            return null;
        }

        return [
            'name' => $file['name'],
            'content' => $file['content'],
        ];
    }
}
