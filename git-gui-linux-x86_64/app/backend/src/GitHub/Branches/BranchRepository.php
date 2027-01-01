<?php
/**
 * Làm gì: Đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Branches;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\GitHubException;

final class BranchRepository
{
    private readonly \App\GitHub\Repository\RepositoryAccess $access;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     */
    public function __construct(
        GitHubApiClient $client = new GitHubApiClient(),
        GitHubSessionStore $store = new GitHubSessionStore(),
        ?GitHubCliClient $cli = null,
    ) {
        $this->access = new \App\GitHub\Repository\RepositoryAccess($client, $store, $cli);
    }

    /**
     * Làm gì: Mở phiên làm việc với một kho trên GitHub, đồng thời kiểm tra quyền đọc/ghi.
     */
    public function open(string $owner, string $repo, bool $write = false): array
    {
        return $this->access->open($owner, $repo, $write);
    }

    /**
     * Làm gì: Kiểm tra tên nhánh (nhánh) có hợp lệ theo đúng quy tắc đặt tên nhánh hoặc bản lưu của Git hay không.
     * Cách làm:
     * 1. Kiểm tra các lỗi cơ bản: tên rỗng, dài quá 1024 ký tự, chỉ có một ký tự @, hoặc bắt đầu bằng dấu - (dễ bị hiểu nhầm là cờ lệnh Git).
     * 2. Dùng regex cấm ký tự điều khiển ASCII (\x00-\x20, \x7f), khoảng trắng và các ký tự đặc biệt của Git (~, ^,:, ?, *, [, \).
     * 3. Chặn các chuỗi nguy hiểm hoặc sai luật Git như.., @{, //, bắt đầu/kết thúc bằng /, hoặc kết thúc bằng dấu chấm.
     * 4. Nếu vượt qua hết các bước kiểm tra, đưa ra kết quả nguyên vẹn tên.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function validateName(string $name): string
    {
        // Chặn tên rỗng, quá dài, ký tự điều khiển, khoảng trắng, ký tự đặc biệt của Git (~ ^ : ? * [ \), dấu .., @{, // hoặc đầu/cuối không hợp lệ.
        if ($name === '' || strlen($name) > 1024 || $name === '@' || str_starts_with($name, '-')
            || preg_match('/[\x00-\x20\x7f~^:?*\[\\\\]/u', $name) !== 0
            || str_contains($name, '..') || str_contains($name, '@{') || str_contains($name, '//')
            || str_starts_with($name, '/') || str_ends_with($name, '/') || str_ends_with($name, '.')) {
            throw new GitHubException('Tên nhánh không hợp lệ. Không dùng khoảng trắng hoặc ký tự đặc biệt của Git.', 400);
        }
        // Kiểm tra từng phân đoạn cách nhau bởi dấu '/': Git cấm phân đoạn bắt đầu bằng '.' hoặc kết thúc bằng '.lock'.
        foreach (explode('/', $name) as $part) {
            if (str_starts_with($part, '.') || str_ends_with($part, '.lock')) throw new GitHubException('Tên nhánh không được có phần bắt đầu bằng dấu chấm hoặc kết thúc bằng .lock.', 400);
        }
        return $name;
    }

    /**
     * Làm gì: Tải thông tin chi tiết của một nhánh cụ thể từ GitHub và xác minh dữ liệu đưa ra kết quả có đáng tin cậy không.
     * Cách làm:
     * 1. Kiểm tra tên nhánh tên.
     * 2. Mã hóa URL tên nhánh bằng (để hỗ trợ cả nhánh có dấu / như feature/a) rồi gọi API branches/{tên}.
     * 3. Kiểm tra dữ liệu GitHub đưa ra kết quả phải có đúng tên nhánh trùng khớp và mã bản lưu Mã nhận diện bản lưu hợp lệ (chuỗi hex 40 ký tự SHA-1 hoặc 64 ký tự SHA-256).
     * 4. Nếu dữ liệu lệch hoặc thiếu, báo lỗi 502 để người dùng tải lại danh sách; ngược lại đưa ra kết quả mảng thông tin nhánh.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function branch(array $scope, string $name): array
    {
        self::validateName($name);
        // Mã hóa URL tên nhánh để tránh lỗi đường dẫn khi nhánh chứa dấu '/' hoặc ký tự đặc biệt được phép.
        $data = $this->get($scope, 'branches/' . rawurlencode($name));
        // Xác minh GitHub trả về đúng tên nhánh yêu cầu và mã commit SHA đúng chuẩn 40 ký tự (SHA-1) hoặc 64 ký tự (SHA-256).
        if (!is_string($data['name'] ?? null) || $data['name'] !== $name
            || !is_string($data['commit']['sha'] ?? null) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $data['commit']['sha'])) {
            throw new GitHubException('GitHub trả về thông tin nhánh không hợp lệ. Hãy tải lại danh sách.', 502);
        }
        return $data;
    }

    /**
     * Làm gì: Gửi yêu cầu đọc dữ liệu (GET) tới một đường dẫn con thuộc kho trên GitHub API.
     */
    public function get(array $scope, string $suffix): array
    {
        return $this->access->get($scope, $suffix);
    }

    /**
     * Làm gì: Gửi yêu cầu thay đổi dữ liệu (POST, PATCH, PUT, DELETE...) tới một đường dẫn con của kho trên GitHub API.
     */
    public function write(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        return $this->access->write($scope, $suffix, $method, $payload);
    }
}
