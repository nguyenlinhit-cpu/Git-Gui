<?php
/**
 * Làm gì: Đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Forks/ForkInput.php: kiểm tra tên tài khoản, tên kho mới và phần mô tả khi tạo bản sao kho.
 */


declare(strict_types=1);


namespace App\GitHub\Forks;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class ForkRepository
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
     */
    public function __construct(
        private readonly RepositoryAccess $access = new RepositoryAccess(),
        private readonly GitHubApiClient $client = new GitHubApiClient(),
    ) {}

    /**
     * Làm gì: Đọc kho nguồn và xác nhận tài khoản đang tạo bản sao.
     * Cách làm:
     * 1. Mở kho, kiểm tra mã nhận diện và mô tả nhận từ GitHub.
     * 2. Đọc tài khoản đang đăng nhập rồi bổ sung thông tin chủ kho nguồn và người thao tác.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     */
    public function open(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        $source = $scope['metadata'];
        if (!is_int($source['id'] ?? null) || $source['id'] < 1) throw new GitHubException('GitHub trả về repo nguồn thiếu ID hợp lệ.', 502);
        if (isset($source['description']) && !is_string($source['description'])) throw new GitHubException('GitHub trả về mô tả repo nguồn không hợp lệ.', 502);
        // Xác minh trực tiếp tài khoản đang giữ token với GitHub (GET /user) thay vì chỉ tin dữ liệu lưu tạm.
        $user = $this->client->getJson($scope['token'], 'user');
        $viewer = $user['login'] ?? null;
        if (!is_string($viewer) || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $viewer)) throw new GitHubException('Không xác minh được tài khoản GitHub đang đăng nhập.', 502);
        $sourceOwner = $source['owner']['login'] ?? $owner;
        if (!is_string($sourceOwner)) throw new GitHubException('GitHub trả về chủ repo không hợp lệ.', 502);
        // Chặn tự fork repository của chính tài khoản cá nhân đang đăng nhập.
        if (strcasecmp($viewer, $sourceOwner) === 0) throw new GitHubException('Đây là repository của bạn; không thể fork về cùng tài khoản.', 403);
        // Chặn fork nếu repo nguồn đã bị khóa (disabled) hoặc là repo private nhưng chủ sở hữu tắt cho phép fork.
        if (!empty($source['disabled']) || (!empty($source['private']) && ($source['allow_forking'] ?? null) === false)) throw new GitHubException('Repository này không cho phép fork.', 403);
        return $scope + ['forkViewer' => $viewer, 'sourceOwner' => $sourceOwner];
    }

    /**
     * Làm gì: Liệt kê tài khoản và tổ chức có thể nhận bản sao kho.
     * Cách làm:
     * 1. Thêm tài khoản cá nhân vào danh sách lựa chọn.
     * 2. Đọc từng trang tổ chức mà tài khoản đang là thành viên hoạt động, bỏ chủ kho nguồn.
     * 3. Gom danh sách; giữ cảnh báo nếu không đọc được các tổ chức.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Forks/ForkInput.php: kiểm tra tên tài khoản, tên kho mới và phần mô tả khi tạo bản sao kho.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     */
    public function destinations(array $scope): array
    {
        $owners = [['login' => $scope['forkViewer'], 'type' => 'User']];
        $warning = null;
        try {
            // Tải phân trang toàn bộ tư cách thành viên tổ chức đang hoạt động của người dùng (tối đa 100 tổ chức mỗi trang).
            for ($page = 1; ; $page++) {
                $memberships = $this->client->getJson($scope['token'], 'user/memberships/orgs?state=active&per_page=100&page=' . $page);
                if (!array_is_list($memberships)) throw new GitHubException('GitHub trả về danh sách tổ chức không hợp lệ.', 502);
                foreach ($memberships as $membership) {
                    if (!is_array($membership) || !is_string($membership['organization']['login'] ?? null)) throw new GitHubException('GitHub trả về tổ chức thiếu username.', 502);
                    $login = ForkInput::login($membership['organization']['login']);
                    // Chỉ thêm tổ chức mà người dùng đang active và khác với tổ chức đang sở hữu repo nguồn.
                    if (($membership['state'] ?? null) === 'active' && strcasecmp($login, $scope['sourceOwner']) !== 0) $owners[] = ['login' => $login, 'type' => 'Organization'];
                }
                if (count($memberships) < 100) break;
            }
        } catch (GitHubException $error) {
            // Nếu token thiếu quyền đọc tổ chức (403/404), hạ cấp mềm sang cảnh báo để người dùng vẫn fork được về tài khoản cá nhân.
            if (!in_array($error->status, [403, 404], true)) throw $error;
            $warning = 'Không tải được tổ chức: ' . $error->getMessage() . ' Bạn vẫn có thể fork về tài khoản cá nhân.';
            error_log('Git GUI: Fork organization options unavailable (HTTP ' . $error->status . ').');
        }
        return ['owners' => $owners, 'warning' => $warning];
    }

    /**
     * Làm gì: Kiểm tra xem kho chủ kho/tên đã tồn tại ở tài khoản/tổ chức đích hay chưa.
     */
    public function find(array $scope, string $owner, string $name): ?array
    {
        try { return $this->client->getJson($scope['token'], 'repos/' . rawurlencode($owner) . '/' . rawurlencode($name)); }
        catch (GitHubException $error) { if ($error->status === 404) return null; throw $error; }
    }

    /**
     * Làm gì: Xác nhận kho đích đúng là bản sao mong đợi trước khi dùng tiếp.
     * Cách làm:
     * 1. Kiểm tra mã nhận diện, chủ kho, tên và dấu xác nhận đây là bản sao.
     * 2. Khi cần, kiểm tra kho đích cùng gốc hoặc có quan hệ cha con với kho nguồn.
     * 3. Gom các thông tin đích đã kiểm tra; báo lỗi nếu có điểm không khớp.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function target(array $raw, array $scope, string $owner, string $name, bool $checkNetwork = true): array
    {
        // Xác minh repo đích phải có cờ fork=true và trùng khớp chính xác cả chủ sở hữu lẫn tên repo mong đợi.
        if (!is_int($raw['id'] ?? null) || $raw['id'] < 1 || ($raw['fork'] ?? false) !== true || !is_string($raw['owner']['login'] ?? null) || !is_string($raw['name'] ?? null)
            || strcasecmp($raw['owner']['login'], $owner) !== 0 || strcasecmp($raw['name'], $name) !== 0) throw new GitHubException('Tên đích đã tồn tại hoặc GitHub trả về fork không khớp. Không thay đổi repo hiện có.', 409);
        $source = $scope['metadata'];
        // Nếu repo nguồn tự nó cũng là một fork, ID gốc của toàn mạng lưới fork nằm ở source.id; ngược lại chính là id của repo nguồn.
        $rootId = $source['source']['id'] ?? $source['id'];
        // Chặn nhầm lẫn với một fork cùng tên nhưng xuất phát từ một dự án gốc hoàn toàn khác.
        if ($checkNetwork && ($raw['source']['id'] ?? null) !== $rootId && ($raw['parent']['id'] ?? null) !== $source['id']) throw new GitHubException('Repository đích không phải fork của nguồn đã chọn. Không thay đổi repo này.', 409);
        return ['id' => $raw['id'], 'owner' => $raw['owner']['login'], 'name' => $raw['name'], 'defaultBranch' => is_string($raw['default_branch'] ?? null) ? $raw['default_branch'] : ''];
    }

    /**
     * Làm gì: Gửi yêu cầu chuẩn bị fork mới lên GitHub API (quá trình tạo fork trên GitHub diễn ra bất đồng bộ nên mã thành công chuẩn là HTTP 202 Accepted).
     * Cách làm:
     * 1. Gửi yêu cầu POST tới {đường dẫn}/forks kèm dữ liệu gửi, chỉ chấp nhận HTTP 202 là thành công.
     * 2. Ghi log xác nhận yêu cầu fork đã được GitHub tiếp nhận.
     * 3. Đưa ra kết quả phần dữ liệu trong kết quả phản hồi.
     * Dùng đến:
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     */
    public function create(array $scope, array $payload): array
    {
        // API tạo fork của GitHub chạy bất đồng bộ và trả HTTP 202 Accepted khi yêu cầu được chấp nhận.
        $result = $this->client->mutateJson($scope['token'], $scope['path'] . '/forks', 'POST', $payload, successStatuses: [202]);
        error_log('Git GUI: Fork request accepted.');
        return $result['data'];
    }

    /**
     * Làm gì: Cập nhật lại trường mô tả (description) cho kho fork vừa tạo.
     */
    public function describe(array $scope, array $target, string $description): void
    {
        $this->client->mutateJson($scope['token'], 'repos/' . rawurlencode($target['owner']) . '/' . rawurlencode($target['name']), 'PATCH', ['description' => $description]);
        error_log('Git GUI: Fork description updated.');
    }

    /**
     * Làm gì: Kiểm tra nhánh mặc định của bản sao đã dùng được hay chưa.
     * Cách làm:
     * 1. Nếu chưa có tên nhánh mặc định thì báo chưa sẵn sàng.
     * 2. Đọc nhánh từ GitHub và kiểm tra đã có mã bản lưu.
     * 3. Coi lỗi chưa tìm thấy hoặc kho còn trống là đang chờ; báo các lỗi khác.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     */
    public function ready(array $scope, array $target): bool
    {
        if ($target['defaultBranch'] === '') return false;
        try {
            // Hỏi trực tiếp Git reference của nhánh mặc định để biết GitHub đã sao chép xong dữ liệu Git chưa.
            $ref = $this->client->getJson($scope['token'], 'repos/' . rawurlencode($target['owner']) . '/' . rawurlencode($target['name']) . '/git/ref/heads/' . rawurlencode($target['defaultBranch']));
            if (!is_string($ref['object']['sha'] ?? null) || $ref['object']['sha'] === '') throw new GitHubException('GitHub trả về nhánh fork chưa hợp lệ.', 502);
            return true;
        } catch (GitHubException $error) {
            // HTTP 404 (chưa có nhánh) hoặc 409 (repo Git vẫn đang trống trong lúc khởi tạo) nghĩa là fork chưa xong -> trả về false để chờ tiếp.
            if (in_array($error->status, [404, 409], true)) return false;
            throw $error;
        }
    }
}
