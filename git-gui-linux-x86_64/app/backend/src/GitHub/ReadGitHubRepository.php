<?php

declare(strict_types=1);

namespace App\GitHub;

use App\Git\GitRunner;

/**
 * Đọc thông tin chi tiết repository GitHub (tổng quan, nhánh, thư mục/tệp, commit mới nhất,
 * contributors, ngôn ngữ, README và nội dung từng tệp) phục vụ giao diện xem repo kiểu GitHub.
 */
final class ReadGitHubRepository
{
    private const MAX_FILE_BYTES = 1_048_576; // 1 MB
    private const MAX_README_BYTES = 131_072; // 128 KB

    /**
     * Bộ từ điển ngôn ngữ chính thức tổng hợp từ GitHub Linguist (languages.yml).
     *
     * @var array{colors: array<string, string>, filenames: array<string, string>, compoundExtensions: array<string, string>, extensions: array<string, string>}|null
     */
    private static ?array $languageCatalogCache = null;

    private readonly GitHubApiClient $client;
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;

    public function __construct(
        ?GitHubApiClient $client = null,
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
    ) {
        $this->client = $client ?? new GitHubApiClient();
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
    }

    /**
     * @return array<string, mixed>
     */
    public function readOverview(string $owner, string $repo, ?string $ref = null, string $path = ''): array
    {
        $owner = $this->validateSegment($owner, 'owner');
        $repo = $this->validateSegment($repo, 'repo');
        $cleanRef = $this->validateRef($ref);
        $cleanPath = $this->validatePath($path);
        $token = $this->requireToken();

        $repoData = $this->apiGet($token, "repos/{$owner}/{$repo}");
        $defaultBranch = is_string($repoData['default_branch'] ?? null) && trim($repoData['default_branch']) !== ''
            ? trim($repoData['default_branch'])
            : 'main';
        $activeBranch = $cleanRef ?? $defaultBranch;

        $entries = $this->fetchEntries($token, $owner, $repo, $activeBranch, $cleanPath);
        $latestCommit = $this->fetchLatestCommit($token, $owner, $repo, $activeBranch, $cleanPath);

        // Các khối sidebar/metadata chỉ cần tải đủ (best-effort để repo rỗng không bị lỗi)
        $branchInfo = $this->fetchBranches($token, $owner, $repo, $activeBranch);
        $branches = $branchInfo['names'];
        $branchSha = $branchInfo['shas'][$activeBranch]
            ?? ($cleanPath === '' && is_array($latestCommit) && $latestCommit['sha'] !== '' ? $latestCommit['sha'] : null);
        $tagsCount = $this->fetchTagsCount($token, $owner, $repo);
        $contributors = $this->fetchContributors($token, $owner, $repo);
        $languages = $this->fetchLanguages(
            $token,
            $owner,
            $repo,
            $activeBranch,
            $defaultBranch,
            $branchSha,
        );
        $readme = $cleanPath === '' ? $this->fetchReadme($token, $owner, $repo, $activeBranch, $entries) : null;

        $ownerInfo = is_array($repoData['owner'] ?? null) ? $repoData['owner'] : [];
        $licenseInfo = is_array($repoData['license'] ?? null) ? $repoData['license'] : [];
        $viewer = $this->store->loadPublic()['user']['login'] ?? '';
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
     * @return array{name: string, path: string, size: int, isBinary: bool, content: string, htmlUrl: string}
     */
    public function readFile(string $owner, string $repo, string $path, ?string $ref = null): array
    {
        $owner = $this->validateSegment($owner, 'owner');
        $repo = $this->validateSegment($repo, 'repo');
        $cleanPath = $this->validatePath($path);
        if ($cleanPath === '') {
            throw new GitHubException('Thiếu đường dẫn tệp cần xem.', 400);
        }
        $cleanRef = $this->validateRef($ref);
        $token = $this->requireToken();

        $encodedPath = self::encodeRepoPath($cleanPath);
        $endpoint = "repos/{$owner}/{$repo}/contents/{$encodedPath}"
            . ($cleanRef !== null ? '?ref=' . rawurlencode($cleanRef) : '');
        $data = $this->apiGet($token, $endpoint);

        if (array_is_list($data) || ($data['type'] ?? '') === 'dir') {
            throw new GitHubException('Đường dẫn được chọn là thư mục, không phải tệp.', 400);
        }

        $size = isset($data['size']) && is_numeric($data['size']) ? (int) $data['size'] : 0;
        if ($size > self::MAX_FILE_BYTES) {
            throw new GitHubException('Tệp vượt quá 1 MB nên không hiển thị trực tiếp.', 413);
        }

        $raw = '';
        if (($data['encoding'] ?? null) === 'base64' && is_string($data['content'] ?? null)) {
            $decoded = base64_decode(str_replace(["\r", "\n"], '', $data['content']), true);
            $raw = is_string($decoded) ? $decoded : '';
        } elseif (is_string($data['content'] ?? null)) {
            $raw = $data['content'];
        }

        $isBinary = str_contains($raw, "\0");

        return [
            'name' => is_string($data['name'] ?? null) && $data['name'] !== '' ? $data['name'] : basename($cleanPath),
            'path' => is_string($data['path'] ?? null) && $data['path'] !== '' ? $data['path'] : $cleanPath,
            'size' => $size > 0 ? $size : strlen($raw),
            'isBinary' => $isBinary,
            'content' => $isBinary ? '' : $raw,
            'htmlUrl' => is_string($data['html_url'] ?? null) ? $data['html_url'] : '',
        ];
    }

    /**
     * Tải tệp ZIP của đúng nhánh đang chọn với tên tệp `<repo>-<nhánh>.zip`.
     *
     * @return array{filename: string, contentType: string, body: string}
     */
    public function downloadZip(string $owner, string $repo, ?string $ref = null): array
    {
        $owner = $this->validateSegment($owner, 'owner');
        $repo = $this->validateSegment($repo, 'repo');
        $cleanRef = $this->validateRef($ref);
        $token = $this->requireToken();

        if ($cleanRef === null) {
            $repoData = $this->apiGet($token, "repos/{$owner}/{$repo}");
            $cleanRef = is_string($repoData['default_branch'] ?? null) && trim($repoData['default_branch']) !== ''
                ? trim($repoData['default_branch'])
                : 'main';
        }

        $endpoint = "repos/{$owner}/{$repo}/zipball/" . self::encodeRepoPath($cleanRef);
        if ($token === 'gh-cli') {
            $realToken = $this->cli->readAuthToken();
            $body = $realToken !== null
                ? $this->client->downloadBinary($realToken, $endpoint)
                : $this->cli->apiGetRaw($endpoint);
        } else {
            $body = $this->client->downloadBinary($token, $endpoint);
        }

        return [
            'filename' => self::buildBranchLabel($repo, $cleanRef) . '.zip',
            'contentType' => 'application/zip',
            'body' => $body,
        ];
    }

    /**
     * Tự động chạy `git clone --branch <nhánh> --single-branch` về thư mục người dùng chọn.
     *
     * @return array{path: string, folderName: string, branch: string, repository: string}
     */
    public function cloneBranch(
        GitRunner $runner,
        string $owner,
        string $repo,
        ?string $ref,
        string $parentDir,
        ?string $remoteUrlOverride = null,
    ): array {
        $owner = $this->validateSegment($owner, 'owner');
        $repo = $this->validateSegment($repo, 'repo');
        $cleanRef = $this->validateRef($ref);
        $token = $this->requireToken();

        if (!is_dir($parentDir)) {
            throw new GitHubException('Thư mục đích không tồn tại: ' . $parentDir, 400);
        }

        if ($cleanRef === null) {
            $repoData = $this->apiGet($token, "repos/{$owner}/{$repo}");
            $cleanRef = is_string($repoData['default_branch'] ?? null) && trim($repoData['default_branch']) !== ''
                ? trim($repoData['default_branch'])
                : 'main';
        }

        $folderName = self::buildBranchLabel($repo, $cleanRef);
        $targetPath = rtrim($parentDir, '/\\') . DIRECTORY_SEPARATOR . $folderName;
        if (file_exists($targetPath)) {
            throw new GitHubException("Thư mục đích đã tồn tại: {$targetPath}", 409);
        }

        $cloneUrl = $remoteUrlOverride ?? "https://github.com/{$owner}/{$repo}.git";
        $realToken = $token === 'gh-cli' ? $this->cli->readAuthToken() : $token;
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

    /**
     * Ghép tên an toàn `<repo>-<nhánh>` cho tệp ZIP và thư mục clone (xử lý ký tự cấm như `/`, `\`, `:`, ...).
     */
    public static function buildBranchLabel(string $repo, string $branch): string
    {
        $cleanBranch = preg_replace('/[\/\\\\:*?"<>|\x00-\x1f]+/', '-', trim($branch));
        $cleanBranch = is_string($cleanBranch) ? trim(preg_replace('/-+/', '-', $cleanBranch) ?? '', " .-\t\r\n") : '';
        if ($cleanBranch === '' || $cleanBranch === '.' || $cleanBranch === '..') {
            $cleanBranch = 'branch';
        }

        return $repo . '-' . $cleanBranch;
    }

    /**
     * @return list<array{name: string, path: string, type: string, size: int}>
     */
    private function fetchEntries(string $token, string $owner, string $repo, string $branch, string $path): array
    {
        $encodedPath = $path !== '' ? '/' . self::encodeRepoPath($path) : '';
        $endpoint = "repos/{$owner}/{$repo}/contents{$encodedPath}?ref=" . rawurlencode($branch);
        try {
            $raw = $this->apiGet($token, $endpoint);
        } catch (GitHubException $ex) {
            if ($ex->status === 404 && $path === '') {
                return [];
            }
            throw $ex;
        }

        if (!array_is_list($raw)) {
            return [];
        }

        $entries = [];
        foreach ($raw as $item) {
            if (!is_array($item) || !is_string($item['name'] ?? null) || $item['name'] === '') {
                continue;
            }
            $entries[] = [
                'name' => $item['name'],
                'path' => is_string($item['path'] ?? null) ? $item['path'] : $item['name'],
                'type' => is_string($item['type'] ?? null) ? $item['type'] : 'file',
                'size' => isset($item['size']) && is_numeric($item['size']) ? (int) $item['size'] : 0,
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            $aDir = $a['type'] === 'dir' ? 0 : 1;
            $bDir = $b['type'] === 'dir' ? 0 : 1;
            if ($aDir !== $bDir) {
                return $aDir <=> $bDir;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $entries;
    }

    /**
     * @return array{sha: string, shortSha: string, message: string, author: string, authorAvatar: string, date: ?string}|null
     */
    private function fetchLatestCommit(string $token, string $owner, string $repo, string $branch, string $path): ?array
    {
        $endpoint = "repos/{$owner}/{$repo}/commits?sha=" . rawurlencode($branch) . '&per_page=1'
            . ($path !== '' ? '&path=' . rawurlencode($path) : '');
        try {
            $list = $this->apiGet($token, $endpoint);
        } catch (GitHubException) {
            return null;
        }
        if (!array_is_list($list) || !is_array($list[0] ?? null)) {
            return null;
        }

        $first = $list[0];
        $sha = is_string($first['sha'] ?? null) ? $first['sha'] : '';
        $commit = is_array($first['commit'] ?? null) ? $first['commit'] : [];
        $authorObj = is_array($first['author'] ?? null) ? $first['author'] : [];
        $commitAuthor = is_array($commit['author'] ?? null) ? $commit['author'] : [];
        $fullMessage = is_string($commit['message'] ?? null) ? trim($commit['message']) : '';
        $subject = $fullMessage !== '' ? (explode("\n", $fullMessage, 2)[0]) : '';

        return [
            'sha' => $sha,
            'shortSha' => substr($sha, 0, 7),
            'message' => $subject,
            'author' => is_string($authorObj['login'] ?? null) && $authorObj['login'] !== ''
                ? $authorObj['login']
                : (is_string($commitAuthor['name'] ?? null) ? $commitAuthor['name'] : ''),
            'authorAvatar' => is_string($authorObj['avatar_url'] ?? null) ? $authorObj['avatar_url'] : '',
            'date' => is_string($commitAuthor['date'] ?? null) ? $commitAuthor['date'] : null,
        ];
    }

    /**
     * @return array{names: list<string>, shas: array<string, string>}
     */
    private function fetchBranches(string $token, string $owner, string $repo, string $fallbackBranch): array
    {
        try {
            $raw = $this->apiGet($token, "repos/{$owner}/{$repo}/branches?per_page=100");
        } catch (GitHubException) {
            return ['names' => [$fallbackBranch], 'shas' => []];
        }
        if (!array_is_list($raw)) {
            return ['names' => [$fallbackBranch], 'shas' => []];
        }
        $names = [];
        $shas = [];
        foreach ($raw as $b) {
            if (!is_array($b) || !is_string($b['name'] ?? null) || $b['name'] === '') {
                continue;
            }
            $name = $b['name'];
            $names[] = $name;
            $sha = is_array($b['commit'] ?? null) && is_string($b['commit']['sha'] ?? null) ? trim($b['commit']['sha']) : '';
            if ($sha !== '') {
                $shas[$name] = $sha;
            }
        }
        if ($names === []) {
            return ['names' => [$fallbackBranch], 'shas' => []];
        }
        if (!in_array($fallbackBranch, $names, true)) {
            array_unshift($names, $fallbackBranch);
        }

        return ['names' => $names, 'shas' => $shas];
    }

    private function fetchTagsCount(string $token, string $owner, string $repo): int
    {
        try {
            $raw = $this->apiGet($token, "repos/{$owner}/{$repo}/tags?per_page=100");
        } catch (GitHubException) {
            return 0;
        }

        return array_is_list($raw) ? count($raw) : 0;
    }

    /**
     * @return list<array{login: string, avatarUrl: string, contributions: int, htmlUrl: string}>
     */
    private function fetchContributors(string $token, string $owner, string $repo): array
    {
        try {
            $raw = $this->apiGet($token, "repos/{$owner}/{$repo}/contributors?per_page=10");
        } catch (GitHubException) {
            return [];
        }
        if (!array_is_list($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $c) {
            if (!is_array($c) || !is_string($c['login'] ?? null) || $c['login'] === '') {
                continue;
            }
            $result[] = [
                'login' => $c['login'],
                'avatarUrl' => is_string($c['avatar_url'] ?? null) ? $c['avatar_url'] : '',
                'contributions' => isset($c['contributions']) && is_numeric($c['contributions']) ? (int) $c['contributions'] : 0,
                'htmlUrl' => is_string($c['html_url'] ?? null) ? $c['html_url'] : ('https://github.com/' . rawurlencode($c['login'])),
            ];
        }

        return $result;
    }

    /**
     * Tính phân bố ngôn ngữ theo nhánh đang chọn:
     * - Nhánh mặc định: dùng `/languages` (Linguist của GitHub).
     * - Nhánh khác: đọc Git Tree đệ quy của đúng nhánh đó để phản ánh chính xác mã nguồn của nhánh.
     *
     * @return list<array{name: string, bytes: int, percent: float}>
     */
    private function fetchLanguages(
        string $token,
        string $owner,
        string $repo,
        string $activeBranch,
        string $defaultBranch,
        ?string $commitSha = null,
    ): array {
        if ($activeBranch !== $defaultBranch) {
            $treeLangs = $this->fetchLanguagesFromTree($token, $owner, $repo, $commitSha ?? $activeBranch);
            if ($treeLangs !== null) {
                return $treeLangs;
            }
        }

        try {
            $raw = $this->apiGet($token, "repos/{$owner}/{$repo}/languages");
        } catch (GitHubException) {
            return [];
        }
        if (array_is_list($raw) || $raw === []) {
            return [];
        }

        $clean = [];
        foreach ($raw as $lang => $bytes) {
            if (is_string($lang) && is_numeric($bytes) && (int) $bytes > 0) {
                $clean[$lang] = (int) $bytes;
            }
        }

        return self::formatLanguageStats($clean);
    }

    /**
     * @return list<array{name: string, bytes: int, percent: float, color: ?string}>|null
     */
    private function fetchLanguagesFromTree(string $token, string $owner, string $repo, string $treeRef): ?array
    {
        try {
            $data = $this->apiGet($token, "repos/{$owner}/{$repo}/git/trees/" . self::encodeRepoPath($treeRef) . '?recursive=1');
        } catch (GitHubException) {
            return null;
        }
        $tree = $data['tree'] ?? null;
        if (!is_array($tree) || !array_is_list($tree)) {
            return null;
        }

        $bytesByLang = [];
        foreach ($tree as $node) {
            if (!is_array($node) || ($node['type'] ?? null) !== 'blob') {
                continue;
            }
            $path = is_string($node['path'] ?? null) ? $node['path'] : '';
            $size = isset($node['size']) && is_numeric($node['size']) ? (int) $node['size'] : 0;
            if ($path === '' || $size <= 0 || self::isVendoredOrMinified($path)) {
                continue;
            }
            $lang = self::detectLanguageFromPath($path);
            if ($lang === null) {
                continue;
            }
            $bytesByLang[$lang] = ($bytesByLang[$lang] ?? 0) + $size;
        }

        return self::formatLanguageStats($bytesByLang);
    }

    private static function isVendoredOrMinified(string $path): bool
    {
        $lower = strtolower(str_replace('\\', '/', $path));
        if (str_ends_with($lower, '.min.js') || str_ends_with($lower, '.min.css')) {
            return true;
        }
        foreach (['vendor/', 'node_modules/', 'bower_components/', 'dist/', 'target/'] as $ignored) {
            if (str_starts_with($lower, $ignored) || str_contains($lower, '/' . $ignored)) {
                return true;
            }
        }

        return false;
    }

    private static function detectLanguageFromPath(string $path): ?string
    {
        $catalog = self::languageCatalog();
        $base = strtolower(basename($path));
        if ($base === '') {
            return null;
        }

        if (isset($catalog['filenames'][$base])) {
            return $catalog['filenames'][$base];
        }
        if (str_starts_with($base, 'dockerfile.')) {
            return 'Dockerfile';
        }
        if (str_starts_with($base, 'makefile.')) {
            return 'Makefile';
        }

        // Kiểm tra phần mở rộng kép trước (ví dụ: .blade.php, .zig.zon, .rs.in)
        $offset = strpos($base, '.');
        while ($offset !== false) {
            $suffix = substr($base, $offset + 1);
            if (str_contains($suffix, '.') && isset($catalog['compoundExtensions'][$suffix])) {
                return $catalog['compoundExtensions'][$suffix];
            }
            $offset = strpos($base, '.', $offset + 1);
        }

        $dot = strrpos($base, '.');
        if ($dot === false) {
            return null;
        }
        $ext = substr($base, $dot + 1);

        return $catalog['extensions'][$ext] ?? null;
    }

    /**
     * @return array{colors: array<string, string>, filenames: array<string, string>, compoundExtensions: array<string, string>, extensions: array<string, string>}
     */
    private static function languageCatalog(): array
    {
        if (self::$languageCatalogCache !== null) {
            return self::$languageCatalogCache;
        }

        $empty = ['colors' => [], 'filenames' => [], 'compoundExtensions' => [], 'extensions' => []];
        $path = __DIR__ . '/github-languages.json';
        $raw = is_file($path) ? @file_get_contents($path) : false;
        if (!is_string($raw) || $raw === '') {
            return self::$languageCatalogCache = $empty;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::$languageCatalogCache = $empty;
        }

        self::$languageCatalogCache = [
            'colors' => is_array($decoded['colors'] ?? null) ? $decoded['colors'] : [],
            'filenames' => is_array($decoded['filenames'] ?? null) ? $decoded['filenames'] : [],
            'compoundExtensions' => is_array($decoded['compoundExtensions'] ?? null) ? $decoded['compoundExtensions'] : [],
            'extensions' => is_array($decoded['extensions'] ?? null) ? $decoded['extensions'] : [],
        ];

        return self::$languageCatalogCache;
    }

    /**
     * @param array<string, int> $bytesByLang
     * @return list<array{name: string, bytes: int, percent: float, color: ?string}>
     */
    private static function formatLanguageStats(array $bytesByLang): array
    {
        $total = array_sum($bytesByLang);
        if ($total <= 0) {
            return [];
        }
        arsort($bytesByLang);
        $colors = self::languageCatalog()['colors'];

        $list = [];
        foreach ($bytesByLang as $lang => $bytes) {
            $pct = round(($bytes / $total) * 100, 1);
            $list[] = [
                'name' => $lang,
                'bytes' => $bytes,
                'percent' => $pct > 0.0 ? $pct : 0.1,
                'color' => $colors[$lang] ?? null,
            ];
        }

        return $list;
    }

    /**
     * @param list<array{name: string, path: string, type: string, size: int}> $entries
     * @return array{name: string, content: string}|null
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
            $file = $this->readFile($owner, $repo, $readmeEntry['path'], $branch);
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

    /**
     * @return array<mixed>
     */
    private function apiGet(string $token, string $endpoint): array
    {
        return $token === 'gh-cli'
            ? $this->cli->apiGetJson($endpoint)
            : $this->client->getJson($token, $endpoint);
    }

    private function requireToken(): string
    {
        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Chưa đăng nhập GitHub. Hãy đăng nhập trước để xem repository.', 401);
        }

        return $token;
    }

    private function validateSegment(string $value, string $field): string
    {
        $clean = trim($value);
        if ($clean === '' || $clean === '.' || $clean === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $clean) !== 1) {
            throw new GitHubException("Tham số {$field} không hợp lệ.", 400);
        }

        return $clean;
    }

    private function validateRef(?string $ref): ?string
    {
        if ($ref === null) {
            return null;
        }
        $clean = trim($ref);
        if ($clean === '') {
            return null;
        }
        if (preg_match('/[\s\x00-\x1f]/', $clean) === 1 || str_contains($clean, '..')) {
            throw new GitHubException('Tên nhánh/tag không hợp lệ.', 400);
        }

        return $clean;
    }

    private function validatePath(string $path): string
    {
        $clean = trim(str_replace('\\', '/', $path), '/');
        if ($clean === '') {
            return '';
        }
        if (preg_match('/[\x00-\x1f]/', $clean) === 1) {
            throw new GitHubException('Đường dẫn tệp không hợp lệ.', 400);
        }
        foreach (explode('/', $clean) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new GitHubException('Đường dẫn tệp không hợp lệ.', 400);
            }
        }

        return $clean;
    }

    private static function encodeRepoPath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
