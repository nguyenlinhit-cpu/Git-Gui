<?php
/**
 * Làm gì: Lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
 * Dùng đến:
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);



namespace App\GitHub\Repository;

use App\GitHub\GitHubException;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;


final class ListGitHubRepositories
{
    private readonly GitHubApiClient $client;
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
     * Dùng đến:
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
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
     * Làm gì: Lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     *
     * @return list<array{
     * name: string,
     * fullName: string,
     * description: ?string,
     * private: bool,
     * fork: bool,
     * language: ?string,
     * defaultBranch: string,
     * stars: int,
     * updatedAt: ?string,
     * htmlUrl: string,
     * cloneUrl: string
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
     * Làm gì: Sắp xếp thông tin kho GitHub theo cách giao diện cần.
     * Cách làm:
     * 1. Đi qua từng kho và bỏ mục thiếu tên hoặc địa chỉ cần thiết.
     * 2. Lấy tên, mô tả, nhánh và quyền xem bằng các giá trị hợp lệ.
     * 3. Gom danh sách đã kiểm tra để hiển thị.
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
