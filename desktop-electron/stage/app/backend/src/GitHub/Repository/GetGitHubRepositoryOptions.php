<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: GetGitHubRepositoryOptions.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Lấy danh sách các lựa chọn có sẵn từ GitHub để điền vào hộp chọn (dropdown)
 *      trong biểu mẫu "Tạo repository mới": gồm danh sách mẫu tệp `.gitignore`
 *      (ví dụ: Node, Python, PHP...) và danh sách giấy phép mã nguồn mở (`licenses`, ví dụ: MIT, Apache-2.0...).
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được gọi từ `App\Http\ApiController::githubRepoOptions()` (endpoint `GET /api/github/repo-options`).
 *    - Gọi tới:
 *      + `GitHubSessionStore::loadToken()` & `path()`: kiểm tra đã đăng nhập và lấy token.
 *      + `GitHubCliClient::apiGetJson()`: gọi API khi phiên đăng nhập là `gh-cli`.
 *      + `GitHubApiClient::getJson()`: gọi REST API trực tiếp khi dùng OAuth token / PAT.
 *      + `GitHubException`: báo lỗi 401 nếu người dùng chưa đăng nhập.
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Kiểm tra phiên đăng nhập GitHub.
 *    - Bước 2: Chọn đúng kênh gọi API (`gh api` hoặc `GitHubApiClient::getJson`).
 *    - Bước 3: Lần lượt tải `gitignore/templates` và `licenses?per_page=100` rồi gộp trả về cho giao diện.
 * ============================================================================
 */

namespace App\GitHub\Repository;

use App\GitHub\GitHubException;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;

final class GetGitHubRepositoryOptions
{
    /**
     * Chức năng: Khởi tạo dịch vụ lấy tùy chọn tạo repository (mẫu `.gitignore` và `license`).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$client` (`GitHubApiClient`), `$store` (`GitHubSessionStore`), `$cli` (`?GitHubCliClient`, tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `GetGitHubRepositoryOptions`).
     * Gọi đến đâu: Khởi tạo mặc định `GitHubApiClient` và `GitHubSessionStore` nếu không truyền vào.
     * Cách hoạt động:
     *   - Lưu sẵn các phụ thuộc vào thuộc tính `readonly` để dùng trong hàm `run()`.
     */
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    /**
     * Chức năng: Tải danh sách mẫu `.gitignore` và danh sách giấy phép (`licenses`) chính thức từ GitHub.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng `['gitignores' => list<string>, 'licenses' => list<array<string, mixed>>]`.
     * Gọi đến đâu: `$this->store->loadToken()`, `$this->store->path()`, `GitHubCliClient::apiGetJson()`,
     *   `$this->client->getJson()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra người dùng đã đăng nhập chưa qua `loadToken()`; chưa thì ném lỗi 401.
     *   - Bước 2: Tạo hàm gọi chung `$get` — nếu dùng phiên `gh-cli` thì gọi qua `GitHubCliClient::apiGetJson()`, ngược lại gọi qua `GitHubApiClient::getJson()`.
     *   - Bước 3: Gọi hai endpoint `gitignore/templates` và `licenses?per_page=100` rồi trả về mảng kết quả.
     */
    public function run(): array
    {
        $token = $this->store->loadToken();
        if ($token === null) throw new GitHubException('Chưa đăng nhập GitHub.', 401);
        // Chọn cùng một hàm gọi cho cả 2 chế độ: phiên gh-cli hoặc phiên OAuth/PAT.
        $get = $token === 'gh-cli'
            ? ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->apiGetJson(...)
            : fn (string $endpoint): array => $this->client->getJson($token, $endpoint);
        return ['gitignores' => $get('gitignore/templates'), 'licenses' => $get('licenses?per_page=100')];
    }
}
