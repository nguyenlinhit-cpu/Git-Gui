<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: ReadGitHubRepository.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Đóng vai trò "trình duyệt xem kho lưu trữ GitHub" thu nhỏ ngay bên trong ứng dụng Git GUI.
 *    - Cung cấp trọn bộ 4 nghiệp vụ chính của màn hình xem chi tiết repo kiểu GitHub:
 *      (a) `readOverview()`: tải tổng quan repo (quyền owner/push/fork, mô tả, sao/fork/license,
 *          danh sách nhánh, số lượng tag, commit mới nhất, cây thư mục/tệp, người đóng góp,
 *          thanh tỷ lệ ngôn ngữ theo đúng nhánh đang chọn, và nội dung tệp README).
 *      (b) `readFile()`: đọc nội dung một tệp văn bản bất kỳ trong repo (giới hạn 1 MB,
 *          tự nhận diện tệp nhị phân để không in ký tự rác).
 *      (c) `downloadZip()`: tải tệp nén `.zip` của đúng nhánh đang xem (`<repo>-<nhánh>.zip`).
 *      (d) `cloneBranch()`: tự động chạy `git clone --branch <nhánh> --single-branch` về máy
 *          kèm cơ chế xác thực tạm thời (không ghi lộ token vào `.git/config`).
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được gọi từ `App\Http\ApiController` trong 4 API:
 *      `GET /api/github/repo`, `GET /api/github/file`, `GET /api/github/zip`, `POST /api/github/clone`.
 *    - Gọi tới:
 *      + `GitHubSessionStore::loadToken()` & `loadPublic()` & `path()`: kiểm tra đăng nhập và tên người đang xem.
 *      + `GitHubApiClient::getJson()` & `downloadBinary()`: đọc dữ liệu JSON và tải ZIP qua HTTP.
 *      + `GitHubCliClient::apiGetJson()`, `apiGetRaw()`, `readAuthToken()`: đọc dữ liệu/ZIP/token khi dùng phiên `gh-cli`.
 *      + `App\Git\GitRunner::run()`: thực thi lệnh `git clone` về máy trong `cloneBranch()`.
 *      + Tệp từ điển `github-languages.json` cùng thư mục: nhận diện ngôn ngữ lập trình và mã màu cho nhánh phụ.
 *      + `GitHubException`: báo lỗi xác thực (401), dữ liệu sai (400), trùng thư mục (409), tệp quá lớn (413), lỗi mạng/git (502).
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Mọi hàm đầu vào đều kiểm tra chặt chẽ `owner`, `repo`, `ref`, `path` để ngăn đường dẫn độc hại (`..`, ký tự điều khiển).
 *    - Với thống kê ngôn ngữ: nhánh mặc định dùng thẳng API `/languages` của GitHub; còn nhánh khác sẽ
 *      quét cây Git đệ quy (`git/trees/...?recursive=1`), bỏ qua thư mục thư viện (`node_modules/`, `vendor/`...)
 *      và đối chiếu từ điển Linguist (`github-languages.json`) để phản ánh đúng mã nguồn của riêng nhánh đó.
 * ============================================================================
 */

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

    /**
     * Chức năng: Khởi tạo dịch vụ đọc thông tin repository GitHub với API client, bộ lưu phiên và CLI client.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$client` (tùy chọn), `$store` (tùy chọn), `$cli` (tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `ReadGitHubRepository`).
     * Gọi đến đâu: Khởi tạo mặc định `GitHubApiClient`, `GitHubSessionStore`, `GitHubCliClient` và gọi `$this->store->path()`.
     * Cách hoạt động:
     *   - Tự tạo các thành phần mặc định nếu không được truyền vào, dùng chung thư mục lưu phiên với `$store`.
     */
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
     * Chức năng: Tải toàn bộ dữ liệu trang tổng quan một repository GitHub tại nhánh và đường dẫn thư mục đang chọn.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$owner` (chủ sở hữu), `$repo` (tên repo), `$ref` (nhánh/tag đang xem, `null` để lấy nhánh mặc định), `$path` (thư mục con đang mở, `''` là thư mục gốc).
     *   - Đầu ra: Mảng dữ liệu đầy đủ gồm `repository` (metadata & quyền `isOwner`/`canPush`/`canFork`), `branch`, `path`, `branches`, `tagsCount`, `latestCommit`, `entries`, `contributors`, `languages`, `readme`.
     * Gọi đến đâu: `$this->validateSegment()`, `$this->validateRef()`, `$this->validatePath()`, `$this->requireToken()`, `$this->apiGet()`,
     *   `$this->fetchEntries()`, `$this->fetchLatestCommit()`, `$this->fetchBranches()`, `$this->fetchTagsCount()`,
     *   `$this->fetchContributors()`, `$this->fetchLanguages()`, `$this->fetchReadme()`, `$this->store->loadPublic()`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra hợp lệ `owner`, `repo`, `ref`, `path` và xác nhận phiên đăng nhập.
     *   - Bước 2: Gọi `repos/<owner>/<repo>` lấy thông tin gốc và xác định nhánh mặc định (`defaultBranch`) cũng như nhánh đang xem (`activeBranch`).
     *   - Bước 3: Lần lượt lấy danh sách tệp/thư mục (`entries`), commit mới nhất tại đường dẫn, danh sách nhánh, số tag, top 10 contributors, thống kê ngôn ngữ theo nhánh, và README (chỉ khi đang ở thư mục gốc).
     *   - Bước 4: Tính toán các cờ quyền (`isOwner`, `canPush`, `canFork`) và ghép thành cấu trúc phản hồi hoàn chỉnh cho giao diện.
     *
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
        // Tìm SHA của nhánh đang xem để tra Git Tree chính xác khi tính ngôn ngữ cho nhánh không phải mặc định.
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
        // Chỉ tải README khi người dùng đang đứng ở thư mục gốc của repository.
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
     * Chức năng: Đọc nội dung một tệp cụ thể trong repository GitHub để hiển thị trên trình xem mã nguồn.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$owner`, `$repo`, `$path` (đường dẫn tệp bắt buộc), `$ref` (nhánh/tag, tùy chọn).
     *   - Đầu ra: Mảng `['name', 'path', 'size', 'isBinary', 'content', 'htmlUrl']` (nếu là tệp nhị phân thì `content` rỗng và `isBinary => true`).
     * Gọi đến đâu: `$this->validateSegment()`, `$this->validatePath()`, `$this->validateRef()`, `$this->requireToken()`,
     *   `self::encodeRepoPath()`, `$this->apiGet()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra hợp lệ tham số và gọi `GET repos/<owner>/<repo>/contents/<path>?ref=...`.
     *   - Bước 2: Nếu đường dẫn trỏ tới thư mục -> báo lỗi 400; nếu kích thước vượt quá 1 MB (`MAX_FILE_BYTES`) -> báo lỗi 413.
     *   - Bước 3: Giải mã nội dung từ Base64 (GitHub luôn trả nội dung tệp mã hóa Base64 có chèn xuống dòng).
     *   - Bước 4: Kiểm tra ký tự NUL (`"\0"`) để phát hiện tệp nhị phân (ảnh, file thực thi, nén...) rồi trả kết quả sạch.
     *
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
        // GitHub chia chuỗi base64 thành nhiều dòng bằng \n, cần xóa \r/\n trước khi base64_decode.
        if (($data['encoding'] ?? null) === 'base64' && is_string($data['content'] ?? null)) {
            $decoded = base64_decode(str_replace(["\r", "\n"], '', $data['content']), true);
            $raw = is_string($decoded) ? $decoded : '';
        } elseif (is_string($data['content'] ?? null)) {
            $raw = $data['content'];
        }

        // Dấu hiệu chuẩn để nhận diện tệp nhị phân: sự xuất hiện của byte NUL (\0).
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
     * Chức năng: Tải tệp nén ZIP của đúng nhánh đang chọn với tên tệp an toàn dạng `<repo>-<nhánh>.zip`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$owner`, `$repo`, `$ref` (tên nhánh/tag, nếu `null` sẽ tự lấy nhánh mặc định của repo).
     *   - Đầu ra: Mảng `['filename' => string, 'contentType' => 'application/zip', 'body' => string]` (dữ liệu nhị phân của tệp ZIP).
     * Gọi đến đâu: `$this->validateSegment()`, `$this->validateRef()`, `$this->requireToken()`, `$this->apiGet()`,
     *   `self::encodeRepoPath()`, `$this->cli->readAuthToken()`, `$this->cli->apiGetRaw()`, `$this->client->downloadBinary()`, `self::buildBranchLabel()`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra hợp lệ tham số và đăng nhập; nếu `$ref` trống thì gọi API lấy `default_branch`.
     *   - Bước 2: Tạo endpoint `repos/<owner>/<repo>/zipball/<ref>` rồi tải dữ liệu nhị phân (ưu tiên tải qua `downloadBinary` dùng token thực để xử lý tốt chuyển hướng 302; dự phòng `gh api` raw).
     *   - Bước 3: Đặt tên tệp `<repo>-<nhánh>.zip` qua `buildBranchLabel()` và trả dữ liệu ZIP về controller.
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
            // Ưu tiên lấy token thực của gh để tải bằng HTTP client (theo 302 ổn định hơn), không được mới dùng `gh api` raw.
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
     * Chức năng: Tự động chạy `git clone --branch <nhánh> --single-branch` tải đúng nhánh đang xem về thư mục người dùng chọn.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$runner` (`GitRunner`), `$owner`, `$repo`, `$ref` (nhánh cần clone hoặc `null` để lấy nhánh mặc định), `$parentDir` (thư mục cha sẽ chứa bản clone), `$remoteUrlOverride` (URL ghi đè, chủ yếu dùng cho kiểm thử).
     *   - Đầu ra: Mảng `['path' => string, 'folderName' => string, 'branch' => string, 'repository' => string]`.
     * Gọi đến đâu: `$this->validateSegment()`, `$this->validateRef()`, `$this->requireToken()`, `$this->apiGet()`,
     *   `self::buildBranchLabel()`, `$this->cli->readAuthToken()`, `$runner->run()` (`git clone`), `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Xác thực `owner`, `repo`, `ref`, kiểm tra đăng nhập và kiểm tra `$parentDir` tồn tại.
     *   - Bước 2: Nếu chưa chỉ định nhánh thì hỏi GitHub lấy `default_branch`, tạo tên thư mục `<repo>-<nhánh>` và báo lỗi 409 nếu đã trùng tên.
     *   - Bước 3: Nếu đang clone từ `https://github.com/` và có token thật, truyền header xác thực tạm qua `GIT_CONFIG_*` (chỉ tồn tại trong tiến trình clone, không lưu xuống `.git/config`).
     *   - Bước 4: Chạy `git clone --branch <ref> --single-branch -- <url> <targetPath>` (timeout 120 giây); nếu thất bại thì ẩn chuỗi token thành `***` trước khi báo lỗi 502.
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

    /**
     * Chức năng: Ghép tên an toàn dạng `<repo>-<nhánh>` cho tên tệp ZIP và thư mục clone (thay thế ký tự cấm trong tên tệp hệ điều hành như `/`, `\`, `:`, `*`, `?`...).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$repo` (tên repository), `$branch` (tên nhánh, ví dụ `feature/login`).
     *   - Đầu ra: Chuỗi an toàn để đặt tên tệp/thư mục (ví dụ `my-app-feature-login`).
     * Gọi đến đâu: `preg_replace()`, `trim()`.
     * Cách hoạt động:
     *   - Bước 1: Thay tất cả ký tự cấm của Windows/Unix và ký tự điều khiển bằng dấu `-`, rồi gộp nhiều dấu `-` liền nhau thành 1 dấu.
     *   - Bước 2: Nếu sau khi làm sạch kết quả bị rỗng hoặc là `.`/`..` thì thay bằng `'branch'`, rồi nối `<repo>-<cleanBranch>`.
     */
    public static function buildBranchLabel(string $repo, string $branch): string
    {
        // Thay mọi ký tự cấm đặt tên tệp (/, \, :, *, ?, ", <, >, |, ký tự điều khiển) bằng '-'.
        $cleanBranch = preg_replace('/[\/\\\\:*?"<>|\x00-\x1f]+/', '-', trim($branch));
        $cleanBranch = is_string($cleanBranch) ? trim(preg_replace('/-+/', '-', $cleanBranch) ?? '', " .-\t\r\n") : '';
        if ($cleanBranch === '' || $cleanBranch === '.' || $cleanBranch === '..') {
            $cleanBranch = 'branch';
        }

        return $repo . '-' . $cleanBranch;
    }

    /**
     * Chức năng: Lấy danh sách các thư mục và tệp tin con bên trong một đường dẫn cụ thể của nhánh, sắp xếp thư mục đứng trước tệp và theo thứ tự ABC.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$owner`, `$repo`, `$branch`, `$path` (`''` là thư mục gốc).
     *   - Đầu ra: Danh sách các mục `['name', 'path', 'type', 'size']` đã sắp xếp.
     * Gọi đến đâu: `self::encodeRepoPath()`, `$this->apiGet()`, `usort()`.
     * Cách hoạt động:
     *   - Bước 1: Gọi `repos/<owner>/<repo>/contents/<path>?ref=<branch>`. Nếu repo còn trống hoàn toàn (404 ở gốc) thì trả mảng rỗng `[]` thay vì báo lỗi.
     *   - Bước 2: Chuẩn hóa từng phần tử thành `name`, `path`, `type`, `size`.
     *   - Bước 3: Sắp xếp bằng `usort()`: đưa tất cả `dir` lên trước `file`, cùng loại thì xếp theo bảng chữ cái không phân biệt hoa thường (`strcasecmp`).
     *
     * @return list<array{name: string, path: string, type: string, size: int}>
     */
    private function fetchEntries(string $token, string $owner, string $repo, string $branch, string $path): array
    {
        $encodedPath = $path !== '' ? '/' . self::encodeRepoPath($path) : '';
        $endpoint = "repos/{$owner}/{$repo}/contents{$encodedPath}?ref=" . rawurlencode($branch);
        try {
            $raw = $this->apiGet($token, $endpoint);
        } catch (GitHubException $ex) {
            // Repo mới tạo chưa có commit nào sẽ trả 404 ở thư mục gốc -> coi như danh sách trống.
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

        // Sắp xếp giống GitHub web: thư mục (dir) luôn đứng trên tệp (file), cùng nhóm xếp theo tên A->Z.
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
     * Chức năng: Lấy thông tin commit mới nhất trên nhánh đang xem (và giới hạn theo thư mục con nếu đang mở thư mục con).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$owner`, `$repo`, `$branch`, `$path`.
     *   - Đầu ra: Mảng `['sha', 'shortSha', 'message', 'author', 'authorAvatar', 'date']`, hoặc `null` nếu repo rỗng / không lấy được.
     * Gọi đến đâu: `$this->apiGet()`.
     * Cách hoạt động:
     *   - Bước 1: Gọi `repos/<owner>/<repo>/commits?sha=<branch>&per_page=1` (kèm `&path=...` nếu có); nếu lỗi thì trả `null`.
     *   - Bước 2: Lấy dòng đầu tiên của lời nhắn commit làm tiêu đề (`subject`), rút gọn mã SHA còn 7 ký tự đầu (`shortSha`), ưu tiên tên đăng nhập GitHub làm `author` rồi trả về.
     *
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
        // Chỉ lấy dòng tiêu đề đầu tiên của commit message để hiển thị gọn trên 1 dòng.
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
     * Chức năng: Lấy danh sách tối đa 100 nhánh của repository kèm mã SHA commit đầu nhánh của từng nhánh.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$owner`, `$repo`, `$fallbackBranch` (nhánh đang chọn hiện tại để luôn đảm bảo xuất hiện trong danh sách).
     *   - Đầu ra: Mảng `['names' => list<string>, 'shas' => array<string, string>]`.
     * Gọi đến đâu: `$this->apiGet()`.
     * Cách hoạt động:
     *   - Bước 1: Gọi `repos/<owner>/<repo>/branches?per_page=100`; nếu lỗi (ví dụ repo rỗng) thì trả danh sách chỉ chứa `$fallbackBranch`.
     *   - Bước 2: Thu thập tên nhánh và `commit.sha` tương ứng; nếu `$fallbackBranch` chưa có trong danh sách (ví dụ repo có >100 nhánh) thì chèn lên đầu danh sách.
     *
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
        // Đảm bảo nhánh hiện đang xem luôn xuất hiện trong hộp chọn nhánh.
        if (!in_array($fallbackBranch, $names, true)) {
            array_unshift($names, $fallbackBranch);
        }

        return ['names' => $names, 'shas' => $shas];
    }

    /**
     * Chức năng: Đếm số lượng tag (tối đa 100) của repository để hiển thị ở thanh thông tin trên cùng.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$owner`, `$repo`.
     *   - Đầu ra: Số nguyên là số lượng tag đếm được (`0` nếu repo chưa có tag hoặc lỗi).
     * Gọi đến đâu: `$this->apiGet()`.
     * Cách hoạt động:
     *   - Gọi `repos/<owner>/<repo>/tags?per_page=100` (best-effort) và trả về độ dài mảng.
     */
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
     * Chức năng: Lấy danh sách tối đa 10 người đóng góp (contributors) hàng đầu của repository để hiện ở thanh bên.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$owner`, `$repo`.
     *   - Đầu ra: Danh sách các mảng `['login', 'avatarUrl', 'contributions', 'htmlUrl']` (trả `[]` nếu repo rỗng hoặc lỗi).
     * Gọi đến đâu: `$this->apiGet()`.
     * Cách hoạt động:
     *   - Gọi `repos/<owner>/<repo>/contributors?per_page=10` (best-effort), bỏ qua mục thiếu `login` và chuẩn hóa trường dữ liệu.
     *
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
     * Chức năng: Tính phân bố ngôn ngữ lập trình theo đúng nhánh đang chọn để vẽ thanh màu ngôn ngữ ở sidebar.
     *   - Nhánh mặc định: dùng thẳng endpoint `/languages` (Linguist chính thức của GitHub).
     *   - Nhánh khác: đọc Git Tree đệ quy của đúng nhánh đó để phản ánh chính xác mã nguồn riêng của nhánh.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$owner`, `$repo`, `$activeBranch`, `$defaultBranch`, `$commitSha` (tùy chọn).
     *   - Đầu ra: Danh sách các ngôn ngữ đã tính phần trăm và gắn mã màu (`name`, `bytes`, `percent`, `color`).
     * Gọi đến đâu: `$this->fetchLanguagesFromTree()`, `$this->apiGet()`, `self::formatLanguageStats()`.
     * Cách hoạt động:
     *   - Bước 1: Nếu đang xem nhánh khác nhánh mặc định -> ưu tiên gọi `fetchLanguagesFromTree()` để tự quét mã nguồn của nhánh đó.
     *   - Bước 2: Nếu đang ở nhánh mặc định (hoặc quét cây thất bại) -> gọi `repos/<owner>/<repo>/languages`, lọc số byte > 0 và chuẩn hóa qua `formatLanguageStats()`.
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
     * Chức năng: Tự tính thống kê dung lượng theo ngôn ngữ cho một nhánh bất kỳ bằng cách đọc toàn bộ Git Tree đệ quy của nhánh đó.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$owner`, `$repo`, `$treeRef` (SHA commit hoặc tên nhánh).
     *   - Đầu ra: Danh sách thống kê ngôn ngữ đã định dạng, hoặc `null` nếu không đọc được cây Git.
     * Gọi đến đâu: `self::encodeRepoPath()`, `$this->apiGet()`, `self::isVendoredOrMinified()`, `self::detectLanguageFromPath()`, `self::formatLanguageStats()`.
     * Cách hoạt động:
     *   - Bước 1: Gọi `repos/<owner>/<repo>/git/trees/<treeRef>?recursive=1` để lấy danh sách mọi tệp (`blob`) và kích thước (`size`) trong nhánh.
     *   - Bước 2: Bỏ qua thư mục, tệp rỗng và tệp thư viện/nén (`isVendoredOrMinified()`), rồi nhận diện ngôn ngữ từng tệp qua `detectLanguageFromPath()` và cộng dồn số byte.
     *   - Bước 3: Định dạng thành tỷ lệ phần trăm + màu sắc bằng `formatLanguageStats()`.
     *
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
            // Chỉ tính các nút kiểu 'blob' (tệp thật), bỏ qua 'tree' (thư mục) và 'commit' (submodule).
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

    /**
     * Chức năng: Kiểm tra xem một đường dẫn tệp có thuộc thư viện bên thứ ba hoặc mã nén (minified) cần loại trừ khỏi thống kê ngôn ngữ hay không.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (đường dẫn tệp tương đối trong repo).
     *   - Đầu ra: `true` nếu nên bỏ qua (`.min.js`, `.min.css`, hoặc nằm trong `vendor/`, `node_modules/`, `bower_components/`, `dist/`, `target/`), ngược lại `false`.
     * Gọi đến đâu: Chỉ dùng các hàm xử lý chuỗi cơ bản của PHP.
     * Cách hoạt động:
     *   - Đổi đường dẫn sang chữ thường, chuẩn hóa dấu `/` rồi kiểm tra đuôi tệp nén và các thư mục thư viện phổ biến.
     */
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

    /**
     * Chức năng: Nhận diện tên ngôn ngữ lập trình của một tệp dựa vào tên tệp hoặc phần mở rộng (tra từ điển GitHub Linguist).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (đường dẫn tệp trong repo).
     *   - Đầu ra: Tên ngôn ngữ (ví dụ `'PHP'`, `'JavaScript'`, `'Dockerfile'`), hoặc `null` nếu không nhận diện được.
     * Gọi đến đâu: `self::languageCatalog()`.
     * Cách hoạt động:
     *   - Bước 1: Lấy tên tệp (`basename`) viết thường; tra khớp chính xác tên tệp đặc biệt (`Makefile`, `CMakeLists.txt`...) hoặc tiền tố `dockerfile.` / `makefile.`.
     *   - Bước 2: Quét phần mở rộng kép trước (ví dụ `.blade.php`, `.zig.zon`) để tránh bị phần mở rộng đơn cuối cùng ghi đè nhầm.
     *   - Bước 3: Cuối cùng mới tra phần mở rộng đơn sau dấu chấm cuối cùng trong bảng `extensions`.
     */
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
     * Chức năng: Tải (và lưu cache trong bộ nhớ) bộ từ điển ngôn ngữ & màu sắc từ tệp `github-languages.json`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng gồm 4 bảng tra cứu: `colors`, `filenames`, `compoundExtensions`, `extensions`.
     * Gọi đến đâu: `is_file()`, `file_get_contents()`, `json_decode()` trên `__DIR__ . '/github-languages.json'`.
     * Cách hoạt động:
     *   - Bước 1: Nếu đã nạp vào biến tĩnh `$languageCatalogCache` trong cùng tiến trình thì trả lại ngay để không phải đọc đĩa lại.
     *   - Bước 2: Đọc và giải mã `github-languages.json`; nếu thiếu tệp hoặc hỏng JSON thì lưu bộ rỗng làm dự phòng an toàn.
     *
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
     * Chức năng: Quy đổi bảng `[ngôn ngữ => số byte]` thành danh sách đã sắp xếp giảm dần kèm tỷ lệ phần trăm và mã màu chính thức của GitHub.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$bytesByLang` (mảng `tenNgonNgu => tongSoByte`).
     *   - Đầu ra: Danh sách các mảng `['name', 'bytes', 'percent', 'color']`.
     * Gọi đến đâu: `array_sum()`, `arsort()`, `self::languageCatalog()`.
     * Cách hoạt động:
     *   - Bước 1: Tính tổng dung lượng; nếu <= 0 thì trả `[]`.
     *   - Bước 2: Sắp xếp giảm dần theo dung lượng, tính phần trăm làm tròn 1 chữ số thập phân (ngôn ngữ quá nhỏ vẫn hiện tối thiểu `0.1%`) và tra mã màu từ từ điển.
     *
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
     * Chức năng: Tìm và đọc nội dung tệp README (`README`, `README.md`, `README.txt` không phân biệt hoa thường) ở thư mục gốc của repository.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token`, `$owner`, `$repo`, `$branch`, `$entries` (danh sách tệp ở thư mục gốc đã tải trước).
     *   - Đầu ra: Mảng `['name' => string, 'content' => string]`, hoặc `null` nếu không có README / quá 128 KB / là tệp nhị phân / rỗng.
     * Gọi đến đâu: `$this->readFile()`.
     * Cách hoạt động:
     *   - Bước 1: Dò trong `$entries` tệp đầu tiên có tên khớp `/^readme(\.md|\.txt)?$/i`.
     *   - Bước 2: Bỏ qua nếu không thấy hoặc lớn hơn `MAX_README_BYTES` (128 KB).
     *   - Bước 3: Gọi `readFile()` (best-effort); bỏ qua nếu tệp nhị phân hoặc chỉ toàn khoảng trắng.
     *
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
     * Chức năng: Hàm gọi GET trung gian giúp tự động chọn đúng kênh (`gh api` khi phiên là `'gh-cli'` hoặc `GitHubApiClient::getJson` khi dùng token).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$token` (token hoặc `'gh-cli'`), `$endpoint` (đường dẫn GitHub REST API).
     *   - Đầu ra: Mảng dữ liệu JSON đã giải mã.
     * Gọi đến đâu: `$this->cli->apiGetJson()` hoặc `$this->client->getJson()`.
     * Cách hoạt động:
     *   - Rẽ nhánh đơn giản dựa vào `$token === 'gh-cli'`.
     *
     * @return array<mixed>
     */
    private function apiGet(string $token, string $endpoint): array
    {
        return $token === 'gh-cli'
            ? $this->cli->apiGetJson($endpoint)
            : $this->client->getJson($token, $endpoint);
    }

    /**
     * Chức năng: Đảm bảo người dùng đã đăng nhập GitHub và trả về token phiên (hoặc ném lỗi 401 nếu chưa đăng nhập).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Chuỗi token không rỗng (hoặc `'gh-cli'`).
     * Gọi đến đâu: `$this->store->loadToken()`, `GitHubException`.
     * Cách hoạt động:
     *   - Gọi `loadToken()`; nếu `null` thì ném lỗi 401 yêu cầu đăng nhập trước.
     */
    private function requireToken(): string
    {
        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Chưa đăng nhập GitHub. Hãy đăng nhập trước để xem repository.', 401);
        }

        return $token;
    }

    /**
     * Chức năng: Kiểm tra tính hợp lệ của một phân đoạn đường dẫn đơn như `owner` hoặc `repo`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$value` (giá trị người dùng gửi), `$field` (tên trường để báo lỗi rõ ràng).
     *   - Đầu ra: Chuỗi đã cắt khoảng trắng nếu hợp lệ; sai thì ném `GitHubException` mã 400.
     * Gọi đến đâu: `GitHubException`.
     * Cách hoạt động:
     *   - Chặn chuỗi rỗng, `.`, `..` và mọi ký tự ngoài `[A-Za-z0-9_.-]` để ngăn chèn đường dẫn lạ vào URL API.
     */
    private function validateSegment(string $value, string $field): string
    {
        $clean = trim($value);
        if ($clean === '' || $clean === '.' || $clean === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $clean) !== 1) {
            throw new GitHubException("Tham số {$field} không hợp lệ.", 400);
        }

        return $clean;
    }

    /**
     * Chức năng: Kiểm tra tên nhánh hoặc tag (`ref`) đầu vào có an toàn trước khi đưa vào URL API hoặc lệnh `git clone`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$ref` (chuỗi hoặc `null`).
     *   - Đầu ra: Chuỗi `ref` đã làm sạch, hoặc `null` nếu không truyền / rỗng; sai định dạng thì ném lỗi 400.
     * Gọi đến đâu: `GitHubException`.
     * Cách hoạt động:
     *   - Chặn khoảng trắng, ký tự điều khiển (`\x00-\x1f`) và chuỗi `..` (vốn là ký tự đặc biệt trong Git revision và path traversal).
     */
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

    /**
     * Chức năng: Chuẩn hóa và kiểm tra an toàn đường dẫn tệp/thư mục tương đối bên trong repository.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (đường dẫn tương đối, có thể dùng `\` hoặc `/`).
     *   - Đầu ra: Đường dẫn chuẩn hóa dùng `/`, không có `/` đầu/cuối (`''` nếu là thư mục gốc); sai thì ném lỗi 400.
     * Gọi đến đâu: `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Đổi `\` sang `/` và cắt dấu `/` thừa hai đầu.
     *   - Bước 2: Chặn ký tự điều khiển và kiểm tra từng đoạn con sau khi tách theo `/` không được rỗng, không phải `.` hay `..`.
     */
    private function validatePath(string $path): string
    {
        $clean = trim(str_replace('\\', '/', $path), '/');
        if ($clean === '') {
            return '';
        }
        if (preg_match('/[\x00-\x1f]/', $clean) === 1) {
            throw new GitHubException('Đường dẫn tệp không hợp lệ.', 400);
        }
        // Chặn mọi phân đoạn rỗng (//) hoặc tương đối (., ..) để ngăn nhảy ra ngoài đường dẫn repo.
        foreach (explode('/', $clean) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new GitHubException('Đường dẫn tệp không hợp lệ.', 400);
            }
        }

        return $clean;
    }

    /**
     * Chức năng: Mã hóa URL từng phân đoạn tên thư mục/tệp nhưng vẫn giữ nguyên dấu `/` ngăn cách (phù hợp với đường dẫn GitHub API).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$path` (ví dụ `docs/tài liệu/readme.md` hoặc `feature/a b`).
     *   - Đầu ra: Chuỗi đã mã hóa từng phần (ví dụ `docs/t%C3%A0i%20li%E1%BB%87u/readme.md`).
     * Gọi đến đâu: `explode()`, `array_map('rawurlencode', ...)`, `implode()`.
     * Cách hoạt động:
     *   - Tách theo `/`, áp dụng `rawurlencode` cho từng phần rồi ghép lại bằng `/`.
     */
    private static function encodeRepoPath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
