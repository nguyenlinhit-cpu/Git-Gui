<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này tải TRANG HỒ SƠ (PROFILE) của một tài khoản cá nhân hoặc tổ chức (Organization) trên GitHub kèm danh sách các repository mới cập nhật gần đây của họ (hỗ trợ phân trang mỗi trang 30 repo).
 * - Giống như việc mở trang cá nhân của ai đó trên GitHub ngay trong ứng dụng Git GUI để xem tiểu sử, số người theo dõi và duyệt qua các dự án của họ.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng bấm vào một tài khoản/tổ chức từ kết quả tìm kiếm hoặc bấm "Xem thêm" để tải trang tiếp theo.
 * - Gọi tới `ParseSearch::login()` để kiểm tra username, `DiscoveryRepository::get()` và `DiscoveryRepository::user()` để tải thông tin hồ sơ & danh sách repo (`GET users/{login}`, `GET users/{login}/repos` hoặc `GET orgs/{login}/repos`), và `ListGitHubRepositories::format()` để chuẩn hóa danh sách repo.
 * - Sử dụng `App\GitHub\GitHubException` khi đầu vào sai (400) hoặc dữ liệu GitHub trả về không đúng định dạng danh sách (502).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra username hợp lệ và số trang nằm trong khoảng an toàn (1 đến 10.000).
 * 2. Tải thông tin tài khoản từ `users/{login}` và chuẩn hóa bằng `DiscoveryRepository::user()`.
 * 3. Phân biệt tài khoản cá nhân (`users/.../repos?type=owner`) hay tổ chức (`orgs/.../repos?type=public`), sắp xếp theo thời gian cập nhật mới nhất giảm dần, lấy 30 repo mỗi trang.
 * 4. Xác minh cấu trúc danh sách repo, định dạng bằng `ListGitHubRepositories::format()`, và tính `nextPage` (nếu nhận đủ 30 repo thì gợi ý trang kế tiếp, ngược lại trả `null`).
 */
namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;
use App\GitHub\Repository\ListGitHubRepositories;

final class GetProfile
{
    /**
     * Chức năng: Khởi tạo dịch vụ lấy hồ sơ người dùng/tổ chức trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `DiscoveryRepository` dùng để gửi yêu cầu đọc tới GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Discovery\DiscoveryRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` để dùng trong hàm `run()`.
     */
    public function __construct(private readonly DiscoveryRepository $repository = new DiscoveryRepository()) {}

    /**
     * Chức năng: Tải thông tin chi tiết của tài khoản/tổ chức `$login` cùng một trang danh sách repository (30 mục/trang) được sắp theo thời điểm cập nhật gần nhất.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$login`: Username GitHub của cá nhân hoặc tổ chức cần xem.
     *   + `$page`: Số thứ tự trang danh sách repo muốn tải (mặc định là `1`, giới hạn `1..10000`).
     * - Đầu ra: Mảng gồm:
     *   + `user`: Thông tin hồ sơ đã chuẩn hóa (`login`, `name`, `bio`, `avatarUrl`, `type`, `publicRepos`, `followers`, `following`...).
     *   + `repos`: Danh sách repository đã được định dạng chuẩn bởi `ListGitHubRepositories::format()`.
     *   + `nextPage`: Số trang tiếp theo (`$page + 1`) nếu còn khả năng có thêm dữ liệu (nhận đủ 30 repo), hoặc `null` nếu đã hết.
     * Gọi đến đâu:
     * - `ParseSearch::login()` để kiểm tra định dạng username.
     * - `DiscoveryRepository::get()` gọi `GET users/{login}` và `GET orgs/{login}/repos` hoặc `GET users/{login}/repos`.
     * - `DiscoveryRepository::user()` để chuẩn hóa thông tin tài khoản.
     * - `ListGitHubRepositories::format()` để chuẩn hóa danh sách repo.
     * - Ném `GitHubException` (400 nếu đầu vào không hợp lệ, 502 nếu danh sách repo trả về bị lỗi cấu trúc).
     * Cách hoạt động:
     * - Bước 1: Xác thực `$login` hợp lệ và `$page` nằm trong khoảng `1..10000`; nếu sai thì ném lỗi 400.
     * - Bước 2: Tải và chuẩn hóa thông tin tài khoản từ `users/{login}`.
     * - Bước 3: Kiểm tra `$user['type']`: nếu là `'Organization'` thì gọi endpoint `orgs/{login}/repos` với `type=public`; nếu là tài khoản cá nhân thì gọi `users/{login}/repos` với `type=owner`, cùng sắp theo `updated` giảm dần, mỗi trang 30 repo.
     * - Bước 4: Kiểm tra dữ liệu trả về phải là một danh sách (list) và mọi phần tử bên trong đều là mảng hợp lệ.
     * - Bước 5: Định dạng danh sách repo và tính `nextPage` (chỉ có trang tiếp khi số repo nhận được đúng bằng 30).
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
