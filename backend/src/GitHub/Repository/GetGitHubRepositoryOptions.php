<?php
/**
 * Làm gì: Đọc các mẫu bỏ qua tệp và giấy phép mà GitHub cho phép chọn khi tạo kho.
 * Dùng đến:
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 */


declare(strict_types=1);



namespace App\GitHub\Repository;

use App\GitHub\GitHubException;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;

final class GetGitHubRepositoryOptions
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc các mẫu bỏ qua tệp và giấy phép mà GitHub cho phép chọn khi tạo kho.
     */
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    /**
     * Làm gì: Đọc các mẫu bỏ qua tệp và giấy phép mà GitHub cho phép chọn khi tạo kho.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Đọc các mẫu bỏ qua tệp và giấy phép mà GitHub cho phép chọn khi tạo kho.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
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
