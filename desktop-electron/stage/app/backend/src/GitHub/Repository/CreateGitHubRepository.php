<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: CreateGitHubRepository.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Xử lý nghiệp vụ tạo một kho lưu trữ (repository) mới trên tài khoản GitHub
 *      của người dùng đang đăng nhập, giống hệt trang "Create a new repository" trên web GitHub.
 *    - Kiểm tra kỹ mọi dữ liệu người dùng nhập (tên repo, mô tả, mẫu `.gitignore`,
 *      giấy phép `license`, thuật toán băm `sha1`/`sha256`) trước khi gửi yêu cầu lên GitHub.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được gọi từ `App\Http\ApiController::githubCreate()` (endpoint `POST /api/github/create`).
 *    - Gọi tới:
 *      + `GitHubSessionStore::loadToken()` & `path()`: đọc token phiên hiện tại.
 *      + `GitHubCliClient::readAuthToken()`: lấy OAuth token thực khi phiên đang dùng chế độ `gh-cli`.
 *      + `GitHubApiClient::createRepository()`: gửi yêu cầu `POST /user/repos` tạo repo mới.
 *      + `GitHubException`: báo lỗi xác thực (401) hoặc dữ liệu không hợp lệ (400).
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Kiểm tra người dùng đã đăng nhập GitHub chưa.
 *    - Bước 2: Rà soát tính hợp lệ của tên repo, độ dài mô tả UTF-8, mẫu `.gitignore`, `license`, thuật toán hash.
 *    - Bước 3: Nếu đăng nhập bằng `gh-cli`, lấy token thật từ GitHub CLI.
 *    - Bước 4: Đóng gói dữ liệu JSON và gọi `GitHubApiClient::createRepository()` rồi trả kết quả (`name`, `owner`).
 * ============================================================================
 */

namespace App\GitHub\Repository;

use App\GitHub\GitHubException;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;

final class CreateGitHubRepository
{
    /**
     * Chức năng: Khởi tạo dịch vụ tạo repository GitHub với các thành phần API client, bộ lưu phiên và CLI client.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$client` (`GitHubApiClient`), `$store` (`GitHubSessionStore`), `$cli` (`?GitHubCliClient`, tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `CreateGitHubRepository`).
     * Gọi đến đâu: Tự khởi tạo mặc định `new GitHubApiClient()` và `new GitHubSessionStore()` nếu không truyền vào.
     * Cách hoạt động:
     *   - Lưu sẵn các phụ thuộc vào thuộc tính `readonly` của class.
     */
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    /**
     * Chức năng: Kiểm tra hợp lệ toàn bộ thông tin cấu hình và tạo repository mới trên GitHub.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$name` (tên repo), `$description` (mô tả tối đa 350 ký tự), `$private` (riêng tư hay công khai),
     *     `$readme` (có tự tạo tệp README không), `$gitignore` (tên mẫu `.gitignore`), `$license` (mã giấy phép), `$hash` (`sha1` hoặc `sha256`).
     *   - Đầu ra: Mảng `['name' => string, 'owner' => string]` của repository vừa tạo thành công.
     * Gọi đến đâu: `$this->store->loadToken()`, `$this->store->path()`, `GitHubCliClient::readAuthToken()`,
     *   `$this->client->createRepository()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Đọc token từ phiên; nếu chưa đăng nhập thì ném lỗi 401.
     *   - Bước 2: Kiểm tra tên repo (1–100 ký tự ASCII hợp lệ, không phải `.` hay `..`), kiểm tra độ dài mô tả UTF-8 (<= 350 ký tự),
     *     và kiểm tra định dạng `hash`, `gitignore`, `license`.
     *   - Bước 3: Nếu phiên là `'gh-cli'`, đọc token thật từ `gh auth token`; nếu thất bại thì báo lỗi 401 yêu cầu đăng nhập lại.
     *   - Bước 4: Gom dữ liệu vào mảng `$payload` (chỉ đính kèm `gitignore_template` và `license_template` khi người dùng có chọn) và gọi API tạo repo.
     */
    public function run(string $name, string $description, bool $private, bool $readme, string $gitignore, string $license, string $hash): array
    {
        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Chưa đăng nhập GitHub. Hãy đăng nhập trước khi tạo repository.', 401);
        }
        $name = trim($name);
        // Chỉ cho phép chữ ASCII, số, dấu chấm, gạch ngang, gạch dưới (1–100 ký tự) và cấm "." hoặc "..".
        if (!preg_match('/\A[A-Za-z0-9_.-]{1,100}\z/', $name) || in_array($name, ['.', '..'], true)) {
            throw new GitHubException('Tên repo phải có 1–100 ký tự, chỉ gồm chữ ASCII, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        }
        // Đếm đúng số ký tự Unicode (kể cả tiếng Việt/emoji) bằng cờ /u và /s (bao gồm xuống dòng).
        $descriptionLength = preg_match_all('/./us', $description);
        if ($descriptionLength === false || $descriptionLength > 350) {
            throw new GitHubException('Mô tả phải là văn bản UTF-8, tối đa 350 ký tự.', 400);
        }
        // Xác thực thuật toán băm Git và định dạng tên mẫu .gitignore / license để tránh dữ liệu rác.
        if (!in_array($hash, ['sha1', 'sha256'], true)
            || ($gitignore !== '' && !preg_match('/\A[A-Za-z0-9_.+ -]{1,100}\z/', $gitignore))
            || ($license !== '' && !preg_match('/\A[a-z0-9.-]{1,100}\z/', $license))) {
            throw new GitHubException('Mẫu .gitignore, license hoặc thuật toán hash không hợp lệ.', 400);
        }
        // Nếu đang dùng phiên GitHub CLI, cần trích xuất OAuth token thật để gọi trực tiếp REST API tạo repo.
        if ($token === 'gh-cli') {
            $cli = $this->cli ?? new GitHubCliClient(null, dirname($this->store->path()));
            $token = $cli->readAuthToken();
            if ($token === null) {
                throw new GitHubException('Không đọc được phiên GitHub CLI. Hãy đăng nhập lại.', 401);
            }
        }
        $payload = ['name' => $name, 'description' => trim($description), 'private' => $private,
            'auto_init' => $readme, 'hash_algorithm' => $hash];
        if ($gitignore !== '') $payload['gitignore_template'] = $gitignore;
        if ($license !== '') $payload['license_template'] = $license;
        $created = $this->client->createRepository($token, $payload);
        return ['name' => $created['name'], 'owner' => $created['owner']['login']];
    }
}
