<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này là lớp truy cập dữ liệu trung tâm cho tính năng KHÁM PHÁ / TÌM KIẾM GITHUB (Discovery): tìm kiếm tài khoản, tổ chức, repository và xem hồ sơ công khai trên GitHub.
 * - Nó đóng vai trò như "người phiên dịch và người gõ cửa" tới GitHub API: tự động chọn đúng cách gọi (bằng HTTP token trực tiếp hoặc qua lệnh `gh` CLI tùy cách người dùng đã đăng nhập), chuyển lỗi 404 thành thông báo tiếng Việt thân thiện, và chuẩn hóa thông tin tài khoản GitHub về cùng một định dạng sạch sẽ.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi bởi `SearchGitHub` và `GetProfile` trong cùng namespace `App\GitHub\Discovery`.
 * - Gọi tới `GitHubSessionStore::loadToken()` để kiểm tra phiên đăng nhập, `GitHubApiClient::getJson()` hoặc `GitHubCliClient::apiGetJson()` để gọi GitHub REST API, `ParseSearch::login()` để kiểm tra username hợp lệ, và ném `GitHubException` khi có lỗi.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Khởi tạo với các công cụ kết nối GitHub (`GitHubApiClient`, `GitHubSessionStore`, tùy chọn `GitHubCliClient`).
 * 2. Khi gọi `get($endpoint)`: kiểm tra người dùng đã đăng nhập chưa; nếu đăng nhập bằng `gh-cli` thì gọi qua `GitHubCliClient`, ngược lại gọi trực tiếp `GitHubApiClient`; bắt lỗi 404 để đổi thành câu báo lỗi dễ hiểu.
 * 3. Khi gọi `user($raw)`: kiểm tra `login` hợp lệ và rút gọn dữ liệu người dùng/tổ chức về các trường chuẩn (`login`, `name`, `bio`, `location`, `company`, `email`, `type`, `avatarUrl`, `publicRepos`, `followers`, `following`).
 */
namespace App\GitHub\Discovery;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;

final class DiscoveryRepository
{
    /**
     * Chức năng: Khởi tạo kho truy cập dữ liệu cho tính năng tìm kiếm và xem hồ sơ GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$client`: Công cụ gọi HTTP tới GitHub API (mặc định tạo mới `GitHubApiClient`).
     *   + `$store`: Nơi lưu/đọc token phiên đăng nhập GitHub (mặc định tạo mới `GitHubSessionStore`).
     *   + `$cli`: Công cụ gọi GitHub qua `gh` CLI nếu người dùng đăng nhập bằng CLI (tùy chọn, mặc định `null`).
     * - Đầu ra: Không trả về giá trị; lưu 3 công cụ vào thuộc tính chỉ đọc của lớp.
     * Gọi đến đâu: Sử dụng `GitHubApiClient`, `GitHubSessionStore`, và `GitHubCliClient`.
     * Cách hoạt động:
     * - Bước 1: Nhận và gắn các phụ thuộc vào thuộc tính chỉ đọc để hàm `get()` sử dụng.
     */
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    /**
     * Chức năng: Gửi yêu cầu đọc (GET) tới một đường dẫn bất kỳ của GitHub API bằng phiên đăng nhập hiện tại của người dùng.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$endpoint` - đường dẫn tương đối trên GitHub REST API (ví dụ: `users/octocat`, `search/repositories?q=...`).
     * - Đầu ra: Mảng dữ liệu JSON đã giải mã từ GitHub; ném `GitHubException` (401 nếu chưa đăng nhập, 404 nếu không tìm thấy/không có quyền, hoặc lỗi khác từ API).
     * Gọi đến đâu:
     * - `GitHubSessionStore::loadToken()` và `GitHubSessionStore::path()`.
     * - `GitHubCliClient::apiGetJson()` (nếu token là `'gh-cli'`) hoặc `GitHubApiClient::getJson()`.
     * - Ném `App\GitHub\GitHubException`.
     * Cách hoạt động:
     * - Bước 1: Tải token phiên đăng nhập từ `$this->store->loadToken()`; nếu rỗng (chưa đăng nhập) thì báo lỗi 401 ngay.
     * - Bước 2: Nếu token có giá trị đặc biệt `'gh-cli'`, gọi API thông qua `GitHubCliClient` (khởi tạo mới nếu chưa truyền vào constructor).
     * - Bước 3: Ngược lại, gọi trực tiếp `$this->client->getJson($token, $endpoint)`.
     * - Bước 4: Bắt ngoại lệ `GitHubException`: nếu mã lỗi là 404 thì đổi thông báo thành câu tiếng Việt rõ ràng hơn cho tính năng tìm kiếm; các mã lỗi khác (như 403 rate limit, 500...) giữ nguyên và ném tiếp.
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
     * Chức năng: Chuẩn hóa dữ liệu thô của một tài khoản/tổ chức GitHub sang cấu trúc đồng nhất và an toàn cho giao diện hiển thị.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$raw` - mảng dữ liệu JSON thô của user/org do GitHub API trả về.
     * - Đầu ra: Mảng chuẩn hóa gồm `login`, `name`, `bio`, `location`, `company`, `email`, `type`, `avatarUrl`, `publicRepos`, `followers`, `following`; ném `GitHubException` (502) nếu thiếu hoặc sai định dạng `login`.
     * Gọi đến đâu: Gọi `ParseSearch::login()` để xác thực username và ném `GitHubException` nếu dữ liệu hỏng.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra trường `login` phải là chuỗi và đúng quy tắc username GitHub qua `ParseSearch::login()`.
     * - Bước 2: Trích xuất an toàn các trường thông tin văn bản (`name`, `bio`, `location`, `company`, `email`, `type`), mặc định chuỗi rỗng `''` nếu thiếu hoặc là `null`.
     * - Bước 3: Ánh xạ `avatar_url` sang `avatarUrl`.
     * - Bước 4: Ánh xạ và ép không âm (`max(0, ...)`) cho các bộ đếm số nguyên (`public_repos` -> `publicRepos`, `followers`, `following`), mặc định `0` nếu thiếu.
     * - Bước 5: Trả về mảng hồ sơ người dùng đã chuẩn hóa.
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
