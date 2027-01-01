<?php
/**
 * Làm gì: Kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 */


declare(strict_types=1);



namespace App\GitHub\Repository;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\GitHubException;

final class RepositoryAccess
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    /**
     * Làm gì: "Mở phiên làm việc" trên một kho GitHub — kiểm tra tên hợp lệ, lấy mã truy cập thật, đọc thông tin và kiểm tra quyền ghi.
     * Cách làm:
     * 1. Kiểm tra cú pháp chủ kho và kho (chặn ký tự lạ và. /..); sai thì báo lỗi 400.
     * 2. Đọc mã truy cập từ phiên (nếu là 'gh-cli' thì trích xuất mã truy cập thật từ gh); không có mã truy cập thì báo lỗi 401.
     * 3. Gọi GET repos/<chủ kho>/<kho> lấy thông tin đi kèm của kho.
     * 4. Nếu yêu cầu write === đúng mà không có quyền ghi thì ném lỗi 403; ngược lại đưa ra kết quả scope.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     */
    public function open(string $owner, string $repo, bool $write = false): array
    {
        if (!preg_match('/\A[A-Za-z0-9-]+\z/', $owner) || !preg_match('/\A[A-Za-z0-9_.-]+\z/', $repo) || in_array($repo, ['.', '..'], true)) {
            throw new GitHubException('Tài khoản hoặc tên repo không hợp lệ.', 400);
        }
        $token = $this->store->loadToken();
        // Nếu người dùng đăng nhập qua gh CLI, lấy OAuth token thực để gọi trực tiếp REST API.
        if ($token === 'gh-cli') $token = ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->readAuthToken();
        if (!$token) throw new GitHubException('Hãy đăng nhập lại GitHub.', 401);
        $path = 'repos/' . rawurlencode($owner) . '/' . rawurlencode($repo);
        $metadata = $this->client->getJson($token, $path, '2026-03-10');
        $archived = !empty($metadata['archived']);
        // Repo đã archived thì kể cả admin cũng không thể ghi thay đổi.
        $canWrite = (!empty($metadata['permissions']['push']) || !empty($metadata['permissions']['admin'])) && !$archived;
        if ($write && !$canWrite) throw new GitHubException('Không có quyền ghi hoặc repository đang được lưu trữ (archived).', 403);
        return ['path' => $path, 'token' => $token, 'metadata' => $metadata, 'canWrite' => $canWrite,
            'canManageIssues' => $canWrite || (!$archived && !empty($metadata['permissions']['triage'])),
            'viewer' => $this->store->loadPublic()['user']['login'] ?? '', 'owner' => $owner, 'repo' => $repo];
    }

    /**
     * Làm gì: Gửi một yêu cầu GET tới đường dẫn con bất kỳ bên trong kho đang mở.
     */
    public function get(array $scope, string $suffix): array
    {
        return $this->client->getJson($scope['token'], $scope['path'] . ($suffix === '' ? '' : '/' . $suffix), '2026-03-10');
    }

    /**
     * Làm gì: Tự động lật từng trang (mỗi trang 100 mục) để lấy toàn bộ danh sách của một tài nguyên (ví dụ toàn bộ nhãn hoặc cộng tác viên).
     * Cách làm:
     * 1. Lặp page từ 1 tăng dần, nối thêm per_page=100&page=<page> vào suffix (tự chọn dấu ? hoặc &).
     * 2. Kiểm tra kết quả đưa ra kết quả có phải danh sách không; không phải thì ném lỗi 502.
     * 3. Gộp các phần tử vào result; hễ một trang đưa ra kết quả ít hơn 100 phần tử nghĩa là đã hết dữ liệu -> dừng vòng lặp và trả kết quả.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function all(array $scope, string $suffix): array
    {
        $result = [];
        for ($page = 1; ; $page++) {
            $items = $this->get($scope, $suffix . (str_contains($suffix, '?') ? '&' : '?') . 'per_page=100&page=' . $page);
            if (!array_is_list($items)) throw new GitHubException('GitHub trả về danh sách không hợp lệ.', 502);
            array_push($result, ...$items);
            // GitHub trả về ít hơn 100 mục nghĩa là đã tới trang cuối cùng.
            if (count($items) < 100) return $result;
        }
    }

    /**
     * Làm gì: Gửi thay đổi trong kho mà tài khoản có quyền ghi.
     */
    public function write(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        if (empty($scope['canWrite'])) throw new GitHubException('Không có quyền ghi repository.', 403);
        return $this->mutate($scope, $suffix, $method, $payload);
    }

    /**
     * Làm gì: Gửi thay đổi được cho phép trong một kho GitHub đang hoạt động.
     * Cách làm:
     * 1. Chặn kho đã chuyển sang chế độ lưu trữ.
     * 2. Gửi đúng loại thao tác và nội dung cho phần kết nối GitHub.
     * 3. Kiểm tra phản hồi theo các mã thành công mà nơi gọi chấp nhận.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     */
    public function mutate(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        if (!empty($scope['metadata']['archived'])) throw new GitHubException('Repository đang được lưu trữ (archived).', 403);
        $result = $this->client->mutateJson($scope['token'], $scope['path'] . ($suffix === '' ? '' : '/' . $suffix), $method, $payload);
        error_log('Git GUI: GitHub repository operation completed (' . $method . ').');
        return $result;
    }

    /**
     * Làm gì: Tìm kiếm danh sách Issue/PR qua GitHub Search API có hỗ trợ phân trang và sắp xếp.
     */
    public function searchIssues(array $scope, string $query, int $page, int $perPage = 30, string $sort = 'created', string $order = 'desc'): array
    {
        return $this->client->getJson($scope['token'], 'search/issues?' . http_build_query(['q' => $query,
            'sort' => $sort, 'order' => $order, 'page' => $page, 'per_page' => $perPage]), '2026-03-10');
    }

    /**
     * Làm gì: Nhờ GitHub chuyển đổi văn bản Markdown (viết trong issue/bình luận) thành HTML xem trước theo đúng ngữ cảnh của kho hiện tại.
     */
    public function markdown(array $scope, string $text): string
    {
        return $this->client->renderMarkdown($scope['token'], $text, $scope['owner'] . '/' . $scope['repo']);
    }
}
