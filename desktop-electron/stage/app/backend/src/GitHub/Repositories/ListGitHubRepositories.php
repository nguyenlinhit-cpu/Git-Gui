<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: Repositories/ListGitHubRepositories.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Lấy danh sách các kho lưu trữ (repository) GitHub của tài khoản đã đăng nhập
 *      và chuẩn hóa về một cấu trúc thống nhất (`nameWithOwner`, `description`, `url`,
 *      `isPrivate`, `isFork`, `defaultBranch`, `updatedAt`).
 *    - Hỗ trợ đồng thời cả hai nguồn dữ liệu: lệnh `gh repo list --json ...` (khi dùng
 *      phiên GitHub CLI) và GitHub REST API `/user/repos` (khi dùng token trực tiếp).
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Thuộc nhóm dịch vụ thao tác kho lưu trữ `App\GitHub\Repositories`.
 *    - Gọi tới:
 *      + `App\GitHub\Auth\GitHubSessionStore::loadToken()` & `path()`: kiểm tra đăng nhập và đọc token.
 *      + `App\GitHub\Api\GitHubCliClient::isAuthenticated()` & `run()`: chạy `gh repo list`.
 *      + `App\GitHub\Api\GitHubApiClient::requestJson()`: gọi `GET /user/repos` khi không dùng `gh-cli`.
 *      + `App\GitHub\GitHubException`: báo lỗi 400 (limit sai), 401 (chưa đăng nhập / hết hạn), 502 (lỗi dữ liệu).
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Kiểm tra tham số số lượng `$limit` nằm trong khoảng 1–100 và kiểm tra phiên đăng nhập.
 *    - Bước 2: Nếu phiên là `gh-cli`, xác nhận CLI còn hiệu lực, chạy `gh repo list --json ...`
 *      và phân tích bằng `self::parseCliJson()`.
 *    - Bước 3: Nếu dùng token thường, gọi REST API `/user/repos` và chuẩn hóa bằng `self::parseApiItems()`.
 * ============================================================================
 */

namespace App\GitHub\Repositories;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;

/**
 * Lấy danh sách repository GitHub của tài khoản đã đăng nhập trong Git GUI.
 */
final class ListGitHubRepositories
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;
    private readonly GitHubApiClient $api;

    /**
     * Chức năng: Khởi tạo dịch vụ lấy danh sách repository với bộ lưu phiên, CLI client và API client.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$store` (tùy chọn), `$cli` (tùy chọn), `$api` (tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `ListGitHubRepositories`).
     * Gọi đến đâu: Khởi tạo mặc định `GitHubSessionStore`, `GitHubCliClient`, `GitHubApiClient` và gọi `$this->store->path()`.
     * Cách hoạt động:
     *   - Nếu không truyền các đối tượng phụ thuộc từ ngoài thì tự tạo bản mặc định với cùng thư mục cấu hình phiên.
     */
    public function __construct(
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
        ?GitHubApiClient $api = null,
    ) {
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
        $this->api = $api ?? new GitHubApiClient();
    }

    /**
     * Chức năng: Lấy tối đa `$limit` repository gần đây của tài khoản GitHub đang đăng nhập.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$limit` (số lượng repository muốn lấy, từ 1 đến 100, mặc định 30).
     *   - Đầu ra: Danh sách các mảng repo chuẩn hóa (`nameWithOwner`, `description`, `url`, `isPrivate`, `isFork`, `defaultBranch`, `updatedAt`).
     * Gọi đến đâu: `$this->store->loadToken()`, `$this->cli->isAuthenticated()`, `$this->cli->run()` (`gh repo list`),
     *   `self::parseCliJson()`, `$this->api->requestJson()`, `self::parseApiItems()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `$limit` hợp lệ (1..100) và đảm bảo đã có token phiên (chưa đăng nhập -> lỗi 401).
     *   - Bước 2: Nếu phiên là `'gh-cli'`: kiểm tra `isAuthenticated()`, chạy `gh repo list --limit <limit> --json ...`, kiểm tra mã thoát và chuyển sang `parseCliJson()`.
     *   - Bước 3: Nếu phiên là token trực tiếp: gọi `GET /user/repos` sắp xếp theo cập nhật mới nhất và chuyển sang `parseApiItems()`.
     *
     * @return list<array{
     *   nameWithOwner: string,
     *   description: string,
     *   url: string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   defaultBranch: ?string,
     *   updatedAt: ?string
     * }>
     */
    public function run(int $limit = 30): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new GitHubException('Số lượng repository (limit) phải từ 1 đến 100.', 400);
        }

        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Bạn cần đăng nhập GitHub trước khi xem danh sách repository.', 401);
        }

        // Nhánh 1: Phiên đăng nhập qua GitHub CLI -> dùng `gh repo list` xuất JSON trực tiếp.
        if ($token === 'gh-cli') {
            if (!$this->cli->isAuthenticated()) {
                throw new GitHubException('Phiên GitHub CLI không còn hiệu lực. Hãy đăng nhập lại.', 401);
            }
            $res = $this->cli->run([
                'repo',
                'list',
                '--limit',
                (string) $limit,
                '--json',
                'nameWithOwner,description,url,isPrivate,isFork,updatedAt,defaultBranchRef',
            ]);
            if ($res['exitCode'] !== 0) {
                $err = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
                throw new GitHubException($err !== '' ? $err : 'Không lấy được danh sách repository từ GitHub CLI.', 502);
            }

            return self::parseCliJson($res['stdout']);
        }

        // Nhánh 2: Phiên đăng nhập bằng OAuth token / PAT -> gọi thẳng REST API `/user/repos`.
        $items = $this->api->getJson(
            $token,
            "/user/repos?sort=updated&per_page={$limit}&affiliation=owner,collaborator,organization_member",
        );

        return self::parseApiItems($items);
    }

    /**
     * Chức năng: Phân tích chuỗi JSON trả về từ lệnh `gh repo list --json ...` thành danh sách repo chuẩn hóa.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$json` (chuỗi JSON thô từ stdout của lệnh `gh`).
     *   - Đầu ra: Danh sách các bản ghi repo đã chuẩn hóa trường dữ liệu.
     * Gọi đến đâu: `json_decode()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Giải mã JSON; nếu không phải mảng hợp lệ thì báo lỗi 502.
     *   - Bước 2: Duyệt từng phần tử, bỏ qua mục thiếu `nameWithOwner` hoặc `url`, trích xuất `defaultBranchRef.name` thành `defaultBranch` rồi trả về danh sách sạch.
     *
     * @return list<array{
     *   nameWithOwner: string,
     *   description: string,
     *   url: string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   defaultBranch: ?string,
     *   updatedAt: ?string
     * }>
     */
    public static function parseCliJson(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new GitHubException('Dữ liệu danh sách repository từ GitHub CLI không hợp lệ.', 502);
        }

        $repos = [];
        foreach ($decoded as $item) {
            if (!is_array($item) || !is_string($item['nameWithOwner'] ?? null) || !is_string($item['url'] ?? null)) {
                continue;
            }
            // GitHub CLI trả nhánh mặc định lồng trong object `defaultBranchRef.name`.
            $defaultBranch = null;
            if (isset($item['defaultBranchRef']['name']) && is_string($item['defaultBranchRef']['name'])) {
                $defaultBranch = $item['defaultBranchRef']['name'];
            }
            $repos[] = [
                'nameWithOwner' => $item['nameWithOwner'],
                'description' => is_string($item['description'] ?? null) ? $item['description'] : '',
                'url' => $item['url'],
                'isPrivate' => (bool) ($item['isPrivate'] ?? false),
                'isFork' => (bool) ($item['isFork'] ?? false),
                'defaultBranch' => $defaultBranch,
                'updatedAt' => is_string($item['updatedAt'] ?? null) ? $item['updatedAt'] : null,
            ];
        }

        return $repos;
    }

    /**
     * Chức năng: Chuyển đổi mảng kết quả từ GitHub REST API (`/user/repos`) sang cùng cấu trúc đầu ra như `parseCliJson()`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$items` (mảng bản ghi thô từ REST API).
     *   - Đầu ra: Danh sách các bản ghi repo đã chuẩn hóa (ánh xạ `full_name` -> `nameWithOwner`, `html_url` -> `url`, `private` -> `isPrivate`, ...).
     * Gọi đến đâu: Không gọi hàm ngoài.
     * Cách hoạt động:
     *   - Duyệt từng phần tử trong `$items`, bỏ qua mục thiếu `full_name` hoặc `html_url`, đổi tên khóa từ `snake_case` sang định dạng thống nhất rồi trả về.
     *
     * @param array<mixed> $items
     * @return list<array{
     *   nameWithOwner: string,
     *   description: string,
     *   url: string,
     *   isPrivate: bool,
     *   isFork: bool,
     *   defaultBranch: ?string,
     *   updatedAt: ?string
     * }>
     */
    public static function parseApiItems(array $items): array
    {
        $repos = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['full_name'] ?? null) || !is_string($item['html_url'] ?? null)) {
                continue;
            }
            $repos[] = [
                'nameWithOwner' => $item['full_name'],
                'description' => is_string($item['description'] ?? null) ? $item['description'] : '',
                'url' => $item['html_url'],
                'isPrivate' => (bool) ($item['private'] ?? false),
                'isFork' => (bool) ($item['fork'] ?? false),
                'defaultBranch' => is_string($item['default_branch'] ?? null) ? $item['default_branch'] : null,
                'updatedAt' => is_string($item['updated_at'] ?? null) ? $item['updated_at'] : null,
            ];
        }

        return $repos;
    }
}
