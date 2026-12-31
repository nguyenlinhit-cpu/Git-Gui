<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: ListGitHubRepositories.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Lấy và chuẩn hóa danh sách các kho lưu trữ (repository) trên GitHub của tài khoản
 *      đang đăng nhập (bao gồm cả kho do mình sở hữu, kho được mời cộng tác và kho thuộc tổ chức),
 *      để hiển thị thành danh sách gọn gàng trên giao diện Git GUI.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được gọi từ `App\Http\ApiController::githubRepos()` (endpoint `GET /api/github/repos`).
 *    - Gọi tới:
 *      + `GitHubSessionStore::loadToken()` & `path()`: kiểm tra đã đăng nhập và lấy token.
 *      + `GitHubCliClient::fetchUserRepos()`: lấy danh sách repo khi phiên đang dùng `gh-cli`.
 *      + `GitHubApiClient::fetchUserRepos()`: lấy danh sách repo qua REST API khi dùng OAuth/PAT.
 *      + `GitHubException`: báo lỗi 401 nếu chưa đăng nhập.
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Kiểm tra phiên đăng nhập GitHub.
 *    - Bước 2: Gọi đúng kênh (`gh api` hoặc HTTP REST API) để lấy dữ liệu thô từ GitHub.
 *    - Bước 3: Đưa dữ liệu thô qua `self::format()` để lọc bỏ mục thiếu tên và chuẩn hóa
 *      các trường về đúng định dạng camelCase mà giao diện frontend mong đợi.
 * ============================================================================
 */

namespace App\GitHub\Repository;

use App\GitHub\GitHubException;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;

/**
 * Liệt kê danh sách repository của tài khoản GitHub đang đăng nhập và repository được cấp quyền cộng tác.
 */
final class ListGitHubRepositories
{
    private readonly GitHubApiClient $client;
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;

    /**
     * Chức năng: Khởi tạo dịch vụ liệt kê repository GitHub với các thành phần API client, bộ lưu phiên và CLI client.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$client` (tùy chọn), `$store` (tùy chọn), `$cli` (tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `ListGitHubRepositories`).
     * Gọi đến đâu: Khởi tạo mặc định `GitHubApiClient`, `GitHubSessionStore`, `GitHubCliClient` và gọi `$this->store->path()`.
     * Cách hoạt động:
     *   - Tự tạo các thành phần mặc định nếu không được truyền từ ngoài, đồng bộ thư mục cấu hình `gh` với thư mục lưu phiên.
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
     * Chức năng: Tải danh sách repository của người dùng đang đăng nhập từ GitHub và chuẩn hóa định dạng.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$perPage` (số lượng repo tối đa cần lấy, mặc định 100).
     *   - Đầu ra: Danh sách các mảng mô tả repo (gồm `name`, `fullName`, `description`, `private`, `fork`, `language`, `defaultBranch`, `stars`, `updatedAt`, `htmlUrl`, `cloneUrl`).
     * Gọi đến đâu: `$this->store->loadToken()`, `$this->cli->fetchUserRepos()`, `$this->client->fetchUserRepos()`, `self::format()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Đọc token từ phiên; nếu chưa đăng nhập thì báo lỗi 401.
     *   - Bước 2: Nếu phiên là `'gh-cli'` thì lấy qua `GitHubCliClient::fetchUserRepos()`; ngược lại lấy qua `GitHubApiClient::fetchUserRepos()`.
     *   - Bước 3: Định dạng lại dữ liệu thô bằng `self::format()` rồi trả về.
     *
     * @return list<array{
     *     name: string,
     *     fullName: string,
     *     description: ?string,
     *     private: bool,
     *     fork: bool,
     *     language: ?string,
     *     defaultBranch: string,
     *     stars: int,
     *     updatedAt: ?string,
     *     htmlUrl: string,
     *     cloneUrl: string
     * }>
     */
    public function run(int $perPage = 100): array
    {
        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Chưa đăng nhập GitHub. Hãy đăng nhập trước để xem repository.', 401);
        }

        $rawRepos = $token === 'gh-cli'
            ? $this->cli->fetchUserRepos($perPage)
            : $this->client->fetchUserRepos($token, $perPage);

        return self::format($rawRepos);
    }

    /**
     * Chức năng: Chuyển đổi danh sách dữ liệu thô từ GitHub API (`snake_case`) sang danh sách sạch (`camelCase`) cho giao diện.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$rawRepos` (mảng các bản ghi JSON thô trả về từ GitHub).
     *   - Đầu ra: Danh sách mảng đã chuẩn hóa, có giá trị mặc định an toàn cho các trường bị thiếu.
     * Gọi đến đâu: Chỉ dùng các hàm xử lý chuỗi/kiểu dữ liệu cơ bản của PHP.
     * Cách hoạt động:
     *   - Bước 1: Duyệt từng phần tử trong `$rawRepos`; bỏ qua phần tử nào không có `name`.
     *   - Bước 2: Điền giá trị mặc định hợp lý khi thiếu dữ liệu (`fullName` mặc định là `name`, `defaultBranch` là `'main'`, `updatedAt` ưu tiên `pushed_at` rồi mới tới `updated_at`, `cloneUrl` tự ghép `.git` từ `html_url` nếu thiếu).
     *   - Bước 3: Thu gom vào mảng `$repos` và trả về.
     */
    public static function format(array $rawRepos): array
    {
        $repos = [];
        foreach ($rawRepos as $item) {
            $name = is_string($item['name'] ?? null) ? trim($item['name']) : '';
            if ($name === '') {
                continue;
            }
            $fullName = is_string($item['full_name'] ?? null) && trim($item['full_name']) !== '' ? trim($item['full_name']) : $name;
            $description = is_string($item['description'] ?? null) && trim($item['description']) !== '' ? trim($item['description']) : null;
            $language = is_string($item['language'] ?? null) && trim($item['language']) !== '' ? trim($item['language']) : null;
            $defaultBranch = is_string($item['default_branch'] ?? null) && trim($item['default_branch']) !== '' ? trim($item['default_branch']) : 'main';
            // Ưu tiên thời điểm push code mới nhất (pushed_at) vì nó phản ánh sát nhất hoạt động code; không có mới dùng updated_at.
            $updatedAt = is_string($item['pushed_at'] ?? null) && trim($item['pushed_at']) !== ''
                ? trim($item['pushed_at'])
                : (is_string($item['updated_at'] ?? null) && trim($item['updated_at']) !== '' ? trim($item['updated_at']) : null);
            $htmlUrl = is_string($item['html_url'] ?? null) ? trim($item['html_url']) : '';
            $cloneUrl = is_string($item['clone_url'] ?? null) ? trim($item['clone_url']) : ($htmlUrl !== '' ? $htmlUrl . '.git' : '');

            $repos[] = [
                'name' => $name,
                'fullName' => $fullName,
                'description' => $description,
                'private' => !empty($item['private']),
                'fork' => !empty($item['fork']),
                'language' => $language,
                'defaultBranch' => $defaultBranch,
                'stars' => isset($item['stargazers_count']) && is_numeric($item['stargazers_count']) ? (int) $item['stargazers_count'] : 0,
                'updatedAt' => $updatedAt,
                'htmlUrl' => $htmlUrl,
                'cloneUrl' => $cloneUrl,
            ];
        }

        return $repos;
    }
}
