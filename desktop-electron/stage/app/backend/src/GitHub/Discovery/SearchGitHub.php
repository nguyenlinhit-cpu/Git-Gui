<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này thực hiện TÌM KIẾM REPOSITORY VÀ TÀI KHOẢN TRÊN GITHUB từ một ô nhập duy nhất trên giao diện.
 * - Tùy vào thứ người dùng nhập (link trực tiếp tới repo, link/@username của tài khoản, hay một từ khóa chung chung), file này sẽ chọn gọi đúng endpoint GitHub tương ứng: tra cứu thẳng repo/user chính xác hoặc tìm kiếm gợi ý song song cả 6 repo và 6 tài khoản khớp nhất.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng gõ hoặc bấm tìm kiếm trên thanh khám phá GitHub.
 * - Gọi tới `ParseSearch::run()` để phân loại chuỗi tìm kiếm, `DiscoveryRepository::get()` và `DiscoveryRepository::user()` để gọi API và chuẩn hóa user, `ListGitHubRepositories::format()` để chuẩn hóa danh sách repo, và ném `GitHubException` khi dữ liệu trả về không hợp lệ (502).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Đưa chuỗi đầu vào qua `ParseSearch::run()` để xác định mục tiêu là `repo`, `user` hay `search`.
 * 2. Nếu là `repo`: gọi thẳng `GET repos/{owner}/{repo}`, chuẩn hóa và trả về duy nhất repo đó cùng `target`.
 * 3. Nếu là `user`: gọi thẳng `GET users/{login}`, chuẩn hóa và trả về duy nhất tài khoản đó cùng `target`.
 * 4. Nếu là `search`: gọi `GET search/repositories` (6 kết quả theo tên) và `GET search/users` (6 kết quả theo username), xác minh dữ liệu, định dạng cả hai danh sách và kèm cờ `incomplete` (nếu GitHub báo kết quả tìm kiếm bị cắt bớt do quá tải/timeout).
 */
namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;
use App\GitHub\Repository\ListGitHubRepositories;

final class SearchGitHub
{
    /**
     * Chức năng: Khởi tạo dịch vụ tìm kiếm tổng hợp trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `DiscoveryRepository` để gửi yêu cầu đọc tới GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Discovery\DiscoveryRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` để dùng trong hàm `run()`.
     */
    public function __construct(private readonly DiscoveryRepository $repository = new DiscoveryRepository()) {}

    /**
     * Chức năng: Phân tích chuỗi tìm kiếm `$input` và truy vấn GitHub để trả về kết quả repo/tài khoản tương ứng.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$input` - nội dung người dùng nhập vào ô tìm kiếm (link GitHub, `owner/repo`, `@username` hoặc từ khóa).
     * - Đầu ra: Mảng gồm:
     *   + `repos`: Danh sách repository khớp (đã định dạng bằng `ListGitHubRepositories::format()`).
     *   + `users`: Danh sách tài khoản khớp (đã chuẩn hóa bằng `DiscoveryRepository::user()`).
     *   + `target`: Thông tin đích chính xác (nếu người dùng nhập thẳng link/repo/`@user`), hoặc `null` nếu tìm theo từ khóa.
     *   + `incomplete` (chỉ có ở chế độ tìm từ khóa): `true` nếu GitHub báo kết quả chưa đầy đủ (`incomplete_results`).
     * Gọi đến đâu:
     * - `ParseSearch::run()` để phân tích đầu vào.
     * - `DiscoveryRepository::get()` tới `repos/{owner}/{repo}`, `users/{login}`, `search/repositories`, `search/users`.
     * - `ListGitHubRepositories::format()` và `DiscoveryRepository::user()`.
     * - Ném `GitHubException` (502) nếu cấu trúc kết quả từ GitHub bị lỗi.
     * Cách hoạt động:
     * - Bước 1: Phân tích `$input` bằng `(new ParseSearch())->run($input)`.
     * - Bước 2: Nhánh `repo` — gọi thẳng `repos/{owner}/{repo}`, định dạng kết quả và kiểm tra bắt buộc có đúng 1 repo với `fullName` chứa dấu `/`, rồi trả về.
     * - Bước 3: Nhánh `user` — gọi thẳng `users/{login}`, chuẩn hóa bằng `DiscoveryRepository::user()` và trả về.
     * - Bước 4: Nhánh `search` — gọi API tìm tối đa 6 repo theo tên (`in:name`) và 6 tài khoản theo username (`in:login`).
     * - Bước 5: Kiểm tra cả hai kết quả đều có trường `items` dạng danh sách và mọi phần tử bên trong là mảng hợp lệ.
     * - Bước 6: Chuẩn hóa danh sách repo và danh sách user rồi trả về cùng cờ `incomplete`.
     */
    public function run(string $input): array
    {
        $target = (new ParseSearch())->run($input);
        // Trường hợp 1: Người dùng chỉ định thẳng một repository (owner/repo hoặc link repo).
        if ($target['kind'] === 'repo') {
            $raw = $this->repository->get('repos/' . rawurlencode($target['owner']) . '/' . rawurlencode($target['repo']));
            $repos = ListGitHubRepositories::format([$raw]);
            // Đảm bảo dữ liệu repo nhận về sau định dạng đầy đủ và hợp lệ (fullName có dạng "owner/repo").
            if (count($repos) !== 1 || !str_contains($repos[0]['fullName'], '/')) throw new GitHubException('GitHub trả về repository không hợp lệ.', 502);
            return ['repos' => $repos, 'users' => [], 'target' => $target];
        }
        // Trường hợp 2: Người dùng chỉ định thẳng một tài khoản (@username hoặc link trang cá nhân).
        if ($target['kind'] === 'user') return ['repos' => [], 'users' => [DiscoveryRepository::user($this->repository->get('users/' . rawurlencode($target['login'])))], 'target' => $target];
        // Trường hợp 3: Từ khóa tìm kiếm tự do -> lấy tối đa 6 gợi ý repository theo tên và 6 tài khoản theo username.
        $query = $target['query'];
        $repos = $this->repository->get('search/repositories?' . http_build_query(['q' => $query . ' in:name', 'per_page' => 6]));
        $users = $this->repository->get('search/users?' . http_build_query(['q' => $query . ' in:login', 'per_page' => 6]));
        // Xác minh cả hai phản hồi tìm kiếm đều chứa danh sách 'items' hợp lệ và từng phần tử là mảng.
        foreach ([$repos, $users] as $result) if (!is_array($result['items'] ?? null) || !array_is_list($result['items'])) throw new GitHubException('GitHub trả về gợi ý không hợp lệ.', 502);
        foreach (array_merge($repos['items'], $users['items']) as $item) if (!is_array($item)) throw new GitHubException('GitHub trả về gợi ý không hợp lệ.', 502);
        // Chuẩn hóa đồng thời cả danh sách repo và user; gắn thêm cờ 'incomplete' nếu GitHub báo kết quả bị rút gọn.
        return ['repos' => ListGitHubRepositories::format($repos['items']), 'users' => array_map(DiscoveryRepository::user(...), $users['items']), 'target' => null,
            'incomplete' => !empty($repos['incomplete_results']) || !empty($users['incomplete_results'])];
    }
}
