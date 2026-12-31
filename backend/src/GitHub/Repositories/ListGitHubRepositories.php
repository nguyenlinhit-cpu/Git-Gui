<?php
/**
 * Làm gì: Liệt kê kho GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đến GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);



namespace App\GitHub\Repositories;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;


final class ListGitHubRepositories
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;
    private readonly GitHubApiClient $api;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để liệt kê kho GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đến GitHub.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
     * Dùng đến:
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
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
     * Làm gì: Liệt kê kho GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đến GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Liệt kê kho GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đến GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     *
     * @return list<array{
     * nameWithOwner: string,
     * description: string,
     * url: string,
     * isPrivate: bool,
     * isFork: bool,
     * defaultBranch: ?string,
     * updatedAt: ?string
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
     * Làm gì: Đọc danh sách kho do chương trình gh đưa ra.
     * Cách làm:
     * 1. Đọc nội dung nhận được theo dạng dữ liệu có tên và giá trị.
     * 2. Kiểm tra từng kho rồi lấy tên, địa chỉ, quyền xem và nhánh mặc định.
     * 3. Gom danh sách để hiển thị giống cách đọc trực tiếp từ GitHub.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     *
     * @return list<array{
     * nameWithOwner: string,
     * description: string,
     * url: string,
     * isPrivate: bool,
     * isFork: bool,
     * defaultBranch: ?string,
     * updatedAt: ?string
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
     * Làm gì: Gom các kho đọc trực tiếp từ GitHub thành danh sách để hiển thị.
     * Cách làm:
     * 1. Đi qua các kho trong dữ liệu nhận được.
     * 2. Giữ các thông tin cần dùng và bỏ mục thiếu thông tin nhận diện.
     * 3. Đưa danh sách về cùng cách ghi với kết quả của gh.
     *
     * @param array<mixed> $items
     * @return list<array{
     * nameWithOwner: string,
     * description: string,
     * url: string,
     * isPrivate: bool,
     * isFork: bool,
     * defaultBranch: ?string,
     * updatedAt: ?string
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
