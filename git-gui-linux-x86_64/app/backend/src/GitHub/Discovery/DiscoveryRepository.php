<?php
/**
 * Làm gì: Đọc dữ liệu tìm kiếm và trang cá nhân từ GitHub bằng tài khoản đang dùng.
 * Dùng đến:
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 * - backend/src/GitHub/Discovery/ParseSearch.php: nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Discovery;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;

final class DiscoveryRepository
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc dữ liệu tìm kiếm và trang cá nhân từ GitHub bằng tài khoản đang.
     */
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    /**
     * Làm gì: Gửi yêu cầu đọc (GET) tới một đường dẫn bất kỳ của GitHub API bằng phiên đăng nhập hiện tại của người.
     * Cách làm:
     * 1. Tải mã truy cập phiên đăng nhập từ phần hỗ trợ đang dùng->; nếu rỗng (chưa đăng nhập) thì báo lỗi 401 ngay.
     * 2. Nếu mã truy cập có giá trị đặc biệt 'gh-cli', gọi API thông qua chương trình gh (chuẩn bị mới nếu chưa truyền vào constructor).
     * 3. Ngược lại, gọi trực tiếp phần hỗ trợ đang dùng->.
     * 4. Bắt ngoại lệ phần hỗ trợ tương ứng: nếu mã lỗi là 404 thì đổi thông báo thành câu tiếng Việt rõ ràng hơn cho tính năng tìm kiếm; các mã lỗi khác (như 403 rate số lượng tối đa, 500...) giữ nguyên và ném tiếp.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     */
    public function get(string $endpoint): array
    {
        $token = $this->store->loadToken();
        // Bắt buộc người dùng phải đăng nhập GitHub trước khi tìm kiếm để tránh giới hạn rate-limit khắt khe của khách ẩn danh.
        if (!$token) throw new GitHubException('Hãy đăng nhập GitHub để tìm repo và tài khoản.', 401);
        try {
            // Hỗ trợ 2 chế độ đăng nhập: qua GitHub CLI ('gh-cli') hoặc bằng OAuth/Personal Access Token trực tiếp.
            if ($token === 'gh-cli') return ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->apiGetJson($endpoint);
            return $this->client->getJson($token, $endpoint);
        } catch (GitHubException $error) {
            // Chuyển lỗi 404 kỹ thuật thành thông báo dễ hiểu cho người dùng khi tài khoản/repo không tồn tại hoặc ở chế độ private.
            if ($error->status === 404) throw new GitHubException('Không tìm thấy tài khoản/repository hoặc bạn chưa có quyền truy cập.', 404);
            throw $error;
        }
    }

    /**
     * Làm gì: Thống nhất cách viết dữ liệu thô của một tài khoản/tổ chức GitHub sang cấu trúc đồng nhất và an toàn cho giao diện hiển thị.
     * Cách làm:
     * 1. Kiểm tra trường login phải là chuỗi và đúng quy tắc username GitHub.
     * 2. Trích xuất an toàn các trường thông tin văn bản (tên, bio, location, company, email, type), mặc định chuỗi rỗng '' nếu thiếu hoặc là không có giá trị.
     * 3. Ánh xạ avatar_url sang thông tin cần.
     * 4. Đưa ra kết quả mảng hồ sơ người dùng đã thống nhất cách viết.
     * Dùng đến:
     * - backend/src/GitHub/Discovery/ParseSearch.php: nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function user(array $raw): array
    {
        $login = $raw['login'] ?? null;
        if (!is_string($login) || !ParseSearch::login($login)) throw new GitHubException('GitHub trả về tài khoản không hợp lệ.', 502);
        $result = ['login' => $login];
        // Trích xuất an toàn các trường mô tả dạng chuỗi, thay giá trị null/không hợp lệ bằng chuỗi rỗng.
        foreach (['name', 'bio', 'location', 'company', 'email', 'type'] as $key) $result[$key] = is_string($raw[$key] ?? null) ? $raw[$key] : '';
        $result['avatarUrl'] = is_string($raw['avatar_url'] ?? null) ? $raw['avatar_url'] : '';
        // Đổi tên trường sang camelCase và đảm bảo các chỉ số đếm luôn là số nguyên >= 0.
        foreach (['public_repos' => 'publicRepos', 'followers' => 'followers', 'following' => 'following'] as $from => $to) $result[$to] = is_int($raw[$from] ?? null) ? max(0, $raw[$from]) : 0;
        return $result;
    }
}
