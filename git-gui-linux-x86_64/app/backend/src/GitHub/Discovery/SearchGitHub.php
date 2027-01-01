<?php
/**
 * Làm gì: Tìm kho hoặc tài khoản GitHub để đưa ra gợi ý phù hợp với nội dung đang nhập.
 * Dùng đến:
 * - backend/src/GitHub/Discovery/DiscoveryRepository.php: đọc dữ liệu tìm kiếm và trang cá nhân từ GitHub bằng tài khoản đang dùng.
 * - backend/src/GitHub/Discovery/ParseSearch.php: nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
 * - backend/src/GitHub/Repository/ListGitHubRepositories.php: lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;
use App\GitHub\Repository\ListGitHubRepositories;

final class SearchGitHub
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tìm kho hoặc tài khoản GitHub để đưa ra gợi ý phù hợp với nội dung đang nhập.
     */
    public function __construct(private readonly DiscoveryRepository $repository = new DiscoveryRepository()) {}

    /**
     * Làm gì: Tìm kho hoặc tài khoản GitHub để đưa ra gợi ý phù hợp với nội dung đang nhập.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tìm kho hoặc tài khoản GitHub để đưa ra gợi ý phù hợp với nội dung đang nhập.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Discovery/ParseSearch.php: nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
     * - backend/src/GitHub/Repository/ListGitHubRepositories.php: lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Discovery/DiscoveryRepository.php: đọc dữ liệu tìm kiếm và trang cá nhân từ GitHub bằng tài khoản đang dùng.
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
