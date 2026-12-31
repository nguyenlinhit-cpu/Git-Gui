<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: RepositoryAccess.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Đóng vai trò "cổng kiểm soát truy cập chung" cho mọi thao tác đọc/ghi trên
 *      một repository GitHub cụ thể (như quản lý Issues, Bình luận, Nhãn Labels,
 *      Cộng tác viên Collaborators, Lịch sử Commits...).
 *    - Thay vì để từng tính năng tự kiểm tra đăng nhập, tự kiểm tra tên owner/repo,
 *      tự kiểm tra quyền ghi hay kiểm tra repo đã bị lưu trữ (`archived`) chưa, tất cả
 *      đều đi qua `open()` để lấy một "thẻ thông hành (`$scope`)" rồi gọi các hàm tiện ích
 *      `get()`, `all()`, `write()`, `mutate()`, `searchIssues()`, `markdown()`.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được sử dụng bởi `App\Http\ApiController` và các nhóm tính năng con:
 *      `App\GitHub\Collaborators\*`, `App\GitHub\History\*`, `App\GitHub\Issues\*`,
 *      `App\GitHub\Labels\*` (phục vụ các API `/api/github/issues*`, `/api/github/labels*`,
 *      `/api/github/collaborators*`, `/api/github/commits*`, `/api/github/history-options`).
 *    - Gọi tới:
 *      + `GitHubSessionStore::loadToken()`, `loadPublic()`, `path()`: đọc token và tên tài khoản đang xem.
 *      + `GitHubCliClient::readAuthToken()`: trích xuất OAuth token thật khi đang đăng nhập kiểu `gh-cli`.
 *      + `GitHubApiClient::getJson()`, `mutateJson()`, `renderMarkdown()`: gọi trực tiếp GitHub REST API (phiên bản `2026-03-10`).
 *      + `GitHubException`: báo lỗi 400 (tên sai), 401 (chưa đăng nhập), 403 (không đủ quyền / repo archived), 502 (dữ liệu sai).
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Tính năng gọi `open($owner, $repo, $write)` để xác thực tên repo, lấy token thật,
 *      tải metadata của repo và kiểm tra quyền (`canWrite`, `canManageIssues`, trạng thái `archived`).
 *    - Bước 2: Dùng mảng `$scope` nhận được để gọi tiếp `get()` (đọc 1 endpoint), `all()` (tự động lật hết các trang),
 *      `write()` / `mutate()` (tạo/sửa/xóa tài nguyên), `searchIssues()` (tìm kiếm issue), hoặc `markdown()` (xem trước Markdown).
 * ============================================================================
 */

namespace App\GitHub\Repository;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\GitHubException;

final class RepositoryAccess
{
    /**
     * Chức năng: Khởi tạo cổng truy cập repository với API client, bộ lưu phiên và CLI client tùy chọn.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$client` (`GitHubApiClient`), `$store` (`GitHubSessionStore`), `$cli` (`?GitHubCliClient`, tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `RepositoryAccess`).
     * Gọi đến đâu: Tự khởi tạo mặc định `new GitHubApiClient()` và `new GitHubSessionStore()` nếu không truyền vào.
     * Cách hoạt động:
     *   - Lưu sẵn các phụ thuộc vào thuộc tính `readonly` để tái sử dụng cho mọi lệnh gọi API.
     */
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    /**
     * Chức năng: "Mở phiên làm việc" trên một repository GitHub — kiểm tra tên hợp lệ, lấy token thật, đọc thông tin và kiểm tra quyền ghi.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$owner` (tên chủ repo), `$repo` (tên repo), `$write` (`true` nếu thao tác sắp tới bắt buộc có quyền ghi, mặc định `false`).
     *   - Đầu ra: Mảng "thẻ thông hành" `$scope` gồm `path`, `token`, `metadata`, `canWrite`, `canManageIssues`, `viewer`, `owner`, `repo`.
     * Gọi đến đâu: `$this->store->loadToken()`, `$this->store->loadPublic()`, `$this->store->path()`,
     *   `GitHubCliClient::readAuthToken()`, `$this->client->getJson()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra cú pháp `$owner` và `$repo` (chặn ký tự lạ và `.` / `..`); sai thì báo lỗi 400.
     *   - Bước 2: Đọc token từ phiên (nếu là `'gh-cli'` thì trích xuất token thật từ `gh`); không có token thì báo lỗi 401.
     *   - Bước 3: Gọi `GET repos/<owner>/<repo>` lấy metadata của repo.
     *   - Bước 4: Tính quyền `canWrite` (có quyền `push` hoặc `admin` và repo không bị `archived`) và `canManageIssues` (có `canWrite` hoặc có quyền `triage` khi chưa `archived`).
     *   - Bước 5: Nếu yêu cầu `$write === true` mà không có quyền ghi thì ném lỗi 403; ngược lại trả về `$scope`.
     */
    public function open(string $owner, string $repo, bool $write = false): array
    {
        if (!preg_match('/\A[A-Za-z0-9-]+\z/', $owner) || !preg_match('/\A[A-Za-z0-9_.-]+\z/', $repo) || in_array($repo, ['.', '..'], true)) {
            throw new GitHubException('Tài khoản hoặc tên repo không hợp lệ.', 400);
        }
        $token = $this->store->loadToken();
        // Nếu người dùng đăng nhập qua gh CLI, lấy OAuth token thực để gọi trực tiếp REST API.
        if ($token === 'gh-cli') $token = ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->readAuthToken();
        if (!$token) throw new GitHubException('Hãy đăng nhập lại GitHub.', 401);
        $path = 'repos/' . rawurlencode($owner) . '/' . rawurlencode($repo);
        $metadata = $this->client->getJson($token, $path, '2026-03-10');
        $archived = !empty($metadata['archived']);
        // Repo đã archived thì kể cả admin cũng không thể ghi thay đổi.
        $canWrite = (!empty($metadata['permissions']['push']) || !empty($metadata['permissions']['admin'])) && !$archived;
        if ($write && !$canWrite) throw new GitHubException('Không có quyền ghi hoặc repository đang được lưu trữ (archived).', 403);
        return ['path' => $path, 'token' => $token, 'metadata' => $metadata, 'canWrite' => $canWrite,
            'canManageIssues' => $canWrite || (!$archived && !empty($metadata['permissions']['triage'])),
            'viewer' => $this->store->loadPublic()['user']['login'] ?? '', 'owner' => $owner, 'repo' => $repo];
    }

    /**
     * Chức năng: Gửi một yêu cầu GET tới đường dẫn con bất kỳ bên trong repository đang mở.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$scope` (mảng trả về từ `open()`), `$suffix` (phần đuôi endpoint, ví dụ `'labels'` hoặc `'issues/12'`).
     *   - Đầu ra: Dữ liệu JSON đã giải mã thành mảng từ GitHub.
     * Gọi đến đâu: `$this->client->getJson()`.
     * Cách hoạt động:
     *   - Nối `$scope['path']` với `$suffix` (nếu khác rỗng) rồi gọi `getJson()` với phiên bản API `2026-03-10`.
     */
    public function get(array $scope, string $suffix): array
    {
        return $this->client->getJson($scope['token'], $scope['path'] . ($suffix === '' ? '' : '/' . $suffix), '2026-03-10');
    }

    /**
     * Chức năng: Tự động lật từng trang (mỗi trang 100 mục) để lấy toàn bộ danh sách của một tài nguyên (ví dụ toàn bộ nhãn hoặc cộng tác viên).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$scope` (từ `open()`), `$suffix` (đường dẫn con của danh sách, có thể đã có sẵn query string).
     *   - Đầu ra: Mảng phẳng chứa tất cả các phần tử gộp lại từ trang 1 đến trang cuối cùng.
     * Gọi đến đâu: `$this->get()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Lặp `$page` từ 1 tăng dần, nối thêm `per_page=100&page=<page>` vào `$suffix` (tự chọn dấu `?` hoặc `&`).
     *   - Bước 2: Kiểm tra kết quả trả về có phải danh sách không; không phải thì ném lỗi 502.
     *   - Bước 3: Gộp các phần tử vào `$result`; hễ một trang trả về ít hơn 100 phần tử nghĩa là đã hết dữ liệu -> dừng vòng lặp và trả kết quả.
     */
    public function all(array $scope, string $suffix): array
    {
        $result = [];
        for ($page = 1; ; $page++) {
            $items = $this->get($scope, $suffix . (str_contains($suffix, '?') ? '&' : '?') . 'per_page=100&page=' . $page);
            if (!array_is_list($items)) throw new GitHubException('GitHub trả về danh sách không hợp lệ.', 502);
            array_push($result, ...$items);
            // GitHub trả về ít hơn 100 mục nghĩa là đã tới trang cuối cùng.
            if (count($items) < 100) return $result;
        }
    }

    /**
     * Chức năng: Thực hiện thao tác thay đổi dữ liệu bắt buộc phải có quyền ghi (`canWrite`) trên repository.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$scope`, `$suffix` (đường dẫn con), `$method` (`POST`/`PATCH`/`PUT`/`DELETE`), `$payload` (dữ liệu gửi lên, tùy chọn).
     *   - Đầu ra: Mảng `['status' => int, 'data' => array]` trả về từ `mutate()`.
     * Gọi đến đâu: `$this->mutate()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra cờ `$scope['canWrite']`; nếu không có quyền ghi thì chặn ngay với lỗi 403.
     *   - Bước 2: Ủy quyền cho `mutate()` gửi yêu cầu thực tế lên GitHub.
     */
    public function write(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        if (empty($scope['canWrite'])) throw new GitHubException('Không có quyền ghi repository.', 403);
        return $this->mutate($scope, $suffix, $method, $payload);
    }

    /**
     * Chức năng: Thực hiện yêu cầu thay đổi dữ liệu (`POST`/`PATCH`/`PUT`/`DELETE`) trên repository miễn là repo chưa bị lưu trữ (`archived`).
     *   (Dùng cho cả thao tác không cần quyền push repo nhưng vẫn cần repo đang mở, ví dụ tạo issue hoặc bình luận.)
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$scope`, `$suffix`, `$method`, `$payload` (tùy chọn).
     *   - Đầu ra: Mảng `['status' => int, 'data' => array]` trả về từ `GitHubApiClient::mutateJson()`.
     * Gọi đến đâu: `$this->client->mutateJson()`, `error_log()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Nếu repo đang ở trạng thái `archived` thì chặn lại với lỗi 403.
     *   - Bước 2: Gọi `mutateJson()` tới `repos/<owner>/<repo>/<suffix>`.
     *   - Bước 3: Ghi nhận một dòng nhật ký nhẹ vào `error_log` và trả về kết quả.
     */
    public function mutate(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        if (!empty($scope['metadata']['archived'])) throw new GitHubException('Repository đang được lưu trữ (archived).', 403);
        $result = $this->client->mutateJson($scope['token'], $scope['path'] . ($suffix === '' ? '' : '/' . $suffix), $method, $payload);
        error_log('Git GUI: GitHub repository operation completed (' . $method . ').');
        return $result;
    }

    /**
     * Chức năng: Tìm kiếm danh sách Issue/PR qua GitHub Search API có hỗ trợ phân trang và sắp xếp.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$scope`, `$query` (chuỗi tìm kiếm cú pháp GitHub), `$page` (số trang), `$perPage` (mặc định 30), `$sort` (mặc định `'created'`), `$order` (`'desc'`/`'asc'`).
     *   - Đầu ra: Mảng kết quả tìm kiếm JSON từ endpoint `search/issues` (gồm `total_count`, `items`, ...).
     * Gọi đến đâu: `$this->client->getJson()`, `http_build_query()`.
     * Cách hoạt động:
     *   - Mã hóa tham số truy vấn thành query string rồi gọi `GET search/issues?...` bằng token trong `$scope`.
     */
    public function searchIssues(array $scope, string $query, int $page, int $perPage = 30, string $sort = 'created', string $order = 'desc'): array
    {
        return $this->client->getJson($scope['token'], 'search/issues?' . http_build_query(['q' => $query,
            'sort' => $sort, 'order' => $order, 'page' => $page, 'per_page' => $perPage]), '2026-03-10');
    }

    /**
     * Chức năng: Nhờ GitHub chuyển đổi văn bản Markdown (viết trong issue/bình luận) thành HTML xem trước theo đúng ngữ cảnh của repo hiện tại.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$scope`, `$text` (nội dung Markdown thô).
     *   - Đầu ra: Chuỗi HTML đã được GitHub dựng sẵn (tự nhận diện `#123`, `@user`, bảng, mã nguồn...).
     * Gọi đến đâu: `$this->client->renderMarkdown()`.
     * Cách hoạt động:
     *   - Truyền token, văn bản Markdown và ngữ cảnh `owner/repo` sang `GitHubApiClient::renderMarkdown()`.
     */
    public function markdown(array $scope, string $text): string
    {
        return $this->client->renderMarkdown($scope['token'], $text, $scope['owner'] . '/' . $scope['repo']);
    }
}
