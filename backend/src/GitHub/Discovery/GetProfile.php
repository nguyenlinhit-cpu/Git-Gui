<?php
/**
 * Làm gì: Đọc thông tin tài khoản GitHub cùng danh sách kho công khai của tài khoản đó.
 * Dùng đến:
 * - backend/src/GitHub/Discovery/DiscoveryRepository.php: đọc dữ liệu tìm kiếm và trang cá nhân từ GitHub bằng tài khoản đang dùng.
 * - backend/src/GitHub/Discovery/ParseSearch.php: nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Repository/ListGitHubRepositories.php: lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
 */


declare(strict_types=1);


namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;
use App\GitHub\Repository\ListGitHubRepositories;

final class GetProfile
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc thông tin tài khoản GitHub cùng danh sách kho công khai của tài khoản đó.
     */
    public function __construct(private readonly DiscoveryRepository $repository = new DiscoveryRepository()) {}

    /**
     * Làm gì: Đọc thông tin tài khoản GitHub cùng danh sách kho công khai của tài khoản đó.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Đọc thông tin tài khoản GitHub cùng danh sách kho công khai của tài khoản đó.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Discovery/ParseSearch.php: nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Discovery/DiscoveryRepository.php: đọc dữ liệu tìm kiếm và trang cá nhân từ GitHub bằng tài khoản đang dùng.
     * - backend/src/GitHub/Repository/ListGitHubRepositories.php: lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
     */
    public function run(string $login, int $page = 1): array
    {
        // Chặn username sai quy tắc hoặc số trang vượt ngưỡng hợp lý trước khi gọi GitHub API.
        if (!ParseSearch::login($login) || $page < 1 || $page > 10000) throw new GitHubException('Username hoặc trang danh sách repo không hợp lệ.', 400);
        $user = DiscoveryRepository::user($this->repository->get('users/' . rawurlencode($login)));
        // Tổ chức (Organization) và người dùng cá nhân (User) dùng hai nhánh endpoint và bộ lọc 'type' khác nhau trên GitHub API.
        $type = $user['type'] === 'Organization' ? 'orgs/' : 'users/';
        $repos = $this->repository->get($type . rawurlencode($user['login']) . '/repos?' . http_build_query(['type' => $type === 'orgs/' ? 'public' : 'owner', 'sort' => 'updated', 'direction' => 'desc', 'per_page' => 30, 'page' => $page]));
        // Xác minh kết quả là danh sách tuần tự và mọi phần tử đều là mảng repo hợp lệ.
        if (!array_is_list($repos)) throw new GitHubException('GitHub trả về danh sách repo không hợp lệ.', 502);
        foreach ($repos as $repo) if (!is_array($repo)) throw new GitHubException('GitHub trả về repository không hợp lệ.', 502);
        // Nếu trang hiện tại trả đủ 30 repo thì còn khả năng có trang tiếp theo; ít hơn 30 nghĩa là đã hết danh sách.
        return ['user' => $user, 'repos' => ListGitHubRepositories::format($repos), 'nextPage' => count($repos) === 30 ? $page + 1 : null];
    }
}
