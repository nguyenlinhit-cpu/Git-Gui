<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này là lớp truy cập dữ liệu và kiểm soát an toàn trung tâm cho toàn bộ quy trình FORK REPOSITORY trên GitHub.
 * - Nó xử lý trọn gói các bước kỹ thuật khó: xác minh repo nguồn có được phép fork không (và không phải repo của chính mình), liệt kê tài khoản cá nhân cùng các tổ chức (Organization) mà người dùng có thể fork về, kiểm tra xung đột tên ở đích (đảm bảo không đụng nhầm repo khác không phải fork của repo nguồn), gửi lệnh tạo fork (HTTP 202), cập nhật mô tả, và thăm dò xem GitHub đã khởi tạo xong nhánh mặc định của fork hay chưa.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi bởi `GetForkOptions`, `CreateFork`, và `GetForkStatus` trong cùng namespace `App\GitHub\Forks`.
 * - Gọi tới `App\GitHub\Repository\RepositoryAccess::open()` để xác thực và tải metadata repo nguồn.
 * - Gọi tới `App\GitHub\Api\GitHubApiClient` (`getJson()` và `mutateJson()`) cho các endpoint: `GET user`, `GET user/memberships/orgs`, `GET repos/{owner}/{name}`, `POST repos/{owner}/{repo}/forks`, `PATCH repos/{owner}/{name}`, `GET repos/{owner}/{name}/git/ref/heads/{branch}`.
 * - Sử dụng `ForkInput::login()` để xác thực tên tổ chức và `GitHubException` cho mọi lỗi nghiệp vụ/mạng.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `open()` mở repo nguồn, xác minh danh tính tài khoản đang đăng nhập (`GET user`), chặn tự fork repo của chính mình và chặn repo bị khóa/tắt fork.
 * 2. `destinations()` gom tài khoản cá nhân và tất cả tổ chức đang hoạt động (trừ tổ chức chính là chủ repo nguồn); nếu thiếu quyền đọc org (403/404) thì vẫn trả về tài khoản cá nhân kèm cảnh báo.
 * 3. `find()` và `target()` kiểm tra repo ở đích có tồn tại chưa và xác minh nó thực sự là fork thuộc cùng mạng lưới repo nguồn.
 * 4. `create()` gửi lệnh tạo fork bất đồng bộ (chấp nhận HTTP 202), `describe()` cập nhật mô tả, và `ready()` kiểm tra nhánh mặc định của fork đã sẵn sàng để mở hay chưa.
 */
namespace App\GitHub\Forks;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class ForkRepository
{
    /**
     * Chức năng: Khởi tạo lớp kho truy cập dữ liệu cho tính năng fork repository trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$access`: Đối tượng `RepositoryAccess` dùng để mở kết nối và xác thực repo nguồn (mặc định tạo mới).
     *   + `$client`: Đối tượng `GitHubApiClient` dùng để gọi các endpoint GitHub cấp tài khoản/tổ chức/fork (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu hai công cụ vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `RepositoryAccess` và `GitHubApiClient`.
     * Cách hoạt động:
     * - Bước 1: Nhận và gắn `$access` và `$client` vào thuộc tính chỉ đọc của lớp.
     */
    public function __construct(
        private readonly RepositoryAccess $access = new RepositoryAccess(),
        private readonly GitHubApiClient $client = new GitHubApiClient(),
    ) {}

    /**
     * Chức năng: Mở repository nguồn, xác minh chính xác tài khoản đang đăng nhập trực tiếp với GitHub, và kiểm tra mọi điều kiện cho phép fork.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository nguồn.
     *   + `$repo`: Tên repository nguồn.
     * - Đầu ra: Mảng `$scope` mở rộng gồm toàn bộ thông tin từ `RepositoryAccess::open()` cộng thêm `forkViewer` (username đang đăng nhập đã xác minh từ API) và `sourceOwner` (chủ sở hữu thực tế của repo nguồn).
     * Gọi đến đâu:
     * - `RepositoryAccess::open()` để lấy token và metadata repo nguồn.
     * - `GitHubApiClient::getJson($token, 'user')` để xác minh danh tính người đăng nhập hiện tại.
     * - Ném `GitHubException` (502 nếu dữ liệu GitHub thiếu/hỏng, 403 nếu là repo của chính mình hoặc repo không cho phép fork).
     * Cách hoạt động:
     * - Bước 1: Gọi `$this->access->open($owner, $repo)` để lấy token và metadata repo nguồn.
     * - Bước 2: Kiểm tra `id` repo nguồn phải là số nguyên dương và `description` (nếu có) phải là chuỗi.
     * - Bước 3: Gọi `GET user` để lấy `login` thực tế đang gắn với token (không chỉ dựa vào cache cục bộ) và kiểm tra định dạng hợp lệ.
     * - Bước 4: Lấy chủ sở hữu repo nguồn (`$sourceOwner`); nếu trùng với người đang đăng nhập (`strcasecmp === 0`), chặn với lỗi 403 vì GitHub không cho fork về cùng một tài khoản.
     * - Bước 5: Chặn với lỗi 403 nếu repo bị vô hiệu hóa (`disabled`) hoặc là repo riêng tư nhưng tắt quyền fork (`allow_forking === false`).
     * - Bước 6: Trả về mảng `$scope` đã bổ sung `forkViewer` và `sourceOwner`.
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
     * Chức năng: Lấy danh sách các nơi nhận fork hợp lệ gồm tài khoản cá nhân và tất cả tổ chức (Organization) mà người dùng đang là thành viên hoạt động (`active`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$scope` - ngữ cảnh mở rộng trả về từ `open()`.
     * - Đầu ra: Mảng `['owners' => list<array{login: string, type: 'User'|'Organization'}>, 'warning' => ?string]`, trong đó `warning` xuất hiện nếu token không có quyền đọc danh sách tổ chức (HTTP 403/404) nhưng người dùng vẫn có thể fork về tài khoản cá nhân.
     * Gọi đến đâu:
     * - `GitHubApiClient::getJson()` gọi lặp phân trang `GET user/memberships/orgs?state=active&per_page=100&page={page}`.
     * - `ForkInput::login()` để xác thực username tổ chức.
     * - `error_log()` ghi log máy chủ khi không tải được danh sách tổ chức.
     * - Ném `GitHubException` (502 nếu cấu trúc trả về hỏng, hoặc ném lại các lỗi mạng/server khác ngoài 403/404).
     * Cách hoạt động:
     * - Bước 1: Khởi tạo danh sách `$owners` luôn có sẵn lựa chọn đầu tiên là tài khoản cá nhân (`forkViewer`, loại `User`).
     * - Bước 2: Lặp phân trang (100 mục/trang) gọi `user/memberships/orgs?state=active` để lấy tất cả tổ chức mà người dùng đang hoạt động.
     * - Bước 3: Kiểm tra từng tổ chức có `organization.login` hợp lệ; chỉ thêm vào danh sách nếu `state === 'active'` và tổ chức đó không phải chính chủ sở hữu repo nguồn (`$scope['sourceOwner']`).
     * - Bước 4: Nếu gặp lỗi 403 hoặc 404 (ví dụ token thiếu quyền `read:org`), không làm hỏng toàn bộ tính năng mà chỉ tạo thông báo `$warning` mềm và ghi log; các lỗi nghiêm trọng khác (như 401, 500) vẫn ném ra ngoài.
     * - Bước 5: Trả về danh sách `owners` cùng `warning`.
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
     * Chức năng: Kiểm tra xem repository `$owner/$name` đã tồn tại ở tài khoản/tổ chức đích hay chưa.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: Ngữ cảnh từ `open()` (dùng `token`).
     *   + `$owner`: Tài khoản/tổ chức đích.
     *   + `$name`: Tên repository đích cần kiểm tra.
     * - Đầu ra: Mảng metadata repository nếu đã tồn tại, hoặc `null` nếu chưa tồn tại (GitHub trả HTTP 404).
     * Gọi đến đâu: Gọi `GitHubApiClient::getJson()` tới `GET repos/{owner}/{name}`.
     * Cách hoạt động:
     * - Bước 1: Gửi yêu cầu `GET repos/{owner}/{name}`.
     * - Bước 2: Nếu tồn tại -> trả về dữ liệu JSON của repo đó.
     * - Bước 3: Nếu gặp `GitHubException` với mã 404 -> coi là chưa tồn tại và trả về `null`; các lỗi khác ném tiếp ra ngoài.
     */
    public function find(array $scope, string $owner, string $name): ?array
    {
        try { return $this->client->getJson($scope['token'], 'repos/' . rawurlencode($owner) . '/' . rawurlencode($name)); }
        catch (GitHubException $error) { if ($error->status === 404) return null; throw $error; }
    }

    /**
     * Chức năng: Xác minh dữ liệu một repository ở nơi đích thực sự là bản fork khớp đúng chủ sở hữu, đúng tên và (khi bật `$checkNetwork`) thuộc cùng mạng lưới fork của repo nguồn.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$raw`: Dữ liệu thô của repository đích trả về từ GitHub (`find()` hoặc `create()`).
     *   + `$scope`: Ngữ cảnh của repo nguồn từ `open()`.
     *   + `$owner`: Tài khoản/tổ chức đích mong đợi.
     *   + `$name`: Tên repository đích mong đợi.
     *   + `$checkNetwork`: Đặt `true` để bắt buộc kiểm tra quan hệ `parent`/`source` khớp với repo nguồn; đặt `false` ngay sau khi nhận phản hồi HTTP 202 bất đồng bộ.
     * - Đầu ra: Mảng chuẩn hóa `['id' => int, 'owner' => string, 'name' => string, 'defaultBranch' => string]`; ném `GitHubException` (409) nếu có bất kỳ sai lệch nào.
     * Gọi đến đâu: Ném `App\GitHub\GitHubException` (409) khi phát hiện xung đột hoặc repo không khớp.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$raw` phải có `id >= 1`, cờ `fork === true`, có đủ `owner.login` và `name` khớp đúng với `$owner` và `$name` mong đợi (không phân biệt hoa/thường); nếu lệch thì báo lỗi 409 để bảo vệ repo hiện có.
     * - Bước 2: Tìm ID gốc của cây fork (`$rootId = $source['source']['id'] ?? $source['id']`, vì repo nguồn bản thân nó cũng có thể là một fork).
     * - Bước 3: Nếu `$checkNetwork = true`, xác minh repo đích có `source.id === $rootId` hoặc `parent.id === $source['id']`; nếu không liên quan -> báo lỗi 409.
     * - Bước 4: Trả về thông tin rút gọn sạch sẽ của fork đích (`id`, `owner`, `name`, `defaultBranch`).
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
     * Chức năng: Gửi yêu cầu khởi tạo fork mới lên GitHub API (quá trình tạo fork trên GitHub diễn ra bất đồng bộ nên mã thành công chuẩn là HTTP 202 Accepted).
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: Ngữ cảnh repo nguồn (dùng `token` và `path`).
     *   + `$payload`: Mảng tùy chọn gửi lên GitHub (`name`, `default_branch_only`, và tùy chọn `organization`).
     * - Đầu ra: Mảng dữ liệu JSON thô của repository fork vừa được GitHub khởi tạo.
     * Gọi đến đâu: Gọi `GitHubApiClient::mutateJson()` tới `POST repos/{owner}/{repo}/forks` với `successStatuses: [202]`, và ghi log bằng `error_log()`.
     * Cách hoạt động:
     * - Bước 1: Gửi yêu cầu `POST` tới `{path}/forks` kèm `$payload`, chỉ chấp nhận HTTP 202 là thành công.
     * - Bước 2: Ghi log xác nhận yêu cầu fork đã được GitHub tiếp nhận.
     * - Bước 3: Trả về phần `data` trong kết quả phản hồi.
     */
    public function create(array $scope, array $payload): array
    {
        // API tạo fork của GitHub chạy bất đồng bộ và trả HTTP 202 Accepted khi yêu cầu được chấp nhận.
        $result = $this->client->mutateJson($scope['token'], $scope['path'] . '/forks', 'POST', $payload, successStatuses: [202]);
        error_log('Git GUI: Fork request accepted.');
        return $result['data'];
    }

    /**
     * Chức năng: Cập nhật lại trường mô tả (`description`) cho repository fork vừa tạo.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: Ngữ cảnh chứa `token`.
     *   + `$target`: Mảng thông tin fork đích (gồm `owner`, `name`).
     *   + `$description`: Nội dung mô tả mới đã được kiểm tra bởi `ForkInput::description()`.
     * - Đầu ra: Không trả về giá trị (`void`); ném `GitHubException` nếu gọi API thất bại.
     * Gọi đến đâu: Gọi `GitHubApiClient::mutateJson()` tới `PATCH repos/{owner}/{name}` và ghi log bằng `error_log()`.
     * Cách hoạt động:
     * - Bước 1: Gửi yêu cầu `PATCH` cập nhật `['description' => $description]` lên repo fork đích.
     * - Bước 2: Ghi log xác nhận đã cập nhật mô tả thành công.
     */
    public function describe(array $scope, array $target, string $description): void
    {
        $this->client->mutateJson($scope['token'], 'repos/' . rawurlencode($target['owner']) . '/' . rawurlencode($target['name']), 'PATCH', ['description' => $description]);
        error_log('Git GUI: Fork description updated.');
    }

    /**
     * Chức năng: Kiểm tra xem bản fork trên GitHub đã hoàn tất quá trình sao chép nền (background job) và sẵn sàng có commit trên nhánh mặc định hay chưa.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: Ngữ cảnh chứa `token`.
     *   + `$target`: Mảng thông tin fork đích (gồm `owner`, `name`, `defaultBranch`).
     * - Đầu ra: `true` nếu nhánh mặc định của fork đã tồn tại và có commit SHA hợp lệ; `false` nếu GitHub vẫn đang sao chép (chưa có `defaultBranch` hoặc API trả 404/409).
     * Gọi đến đâu: Gọi `GitHubApiClient::getJson()` tới `GET repos/{owner}/{name}/git/ref/heads/{defaultBranch}` và ném `GitHubException` nếu phản hồi bất thường (502) hoặc lỗi mạng/quyền khác.
     * Cách hoạt động:
     * - Bước 1: Nếu `$target['defaultBranch']` còn rỗng -> chắc chắn chưa sẵn sàng, trả về `false`.
     * - Bước 2: Hỏi GitHub tham chiếu nhánh mặc định (`git/ref/heads/{defaultBranch}`).
     * - Bước 3: Nếu trả về thành công, kiểm tra bắt buộc có `object.sha` không rỗng rồi trả về `true` (nếu thiếu `sha` -> báo lỗi 502).
     * - Bước 4: Nếu GitHub trả HTTP 404 (nhánh chưa tạo xong) hoặc 409 (repo Git đang trống trong lúc sao chép) -> trả về `false` để giao diện tiếp tục chờ và hỏi lại; các lỗi khác ném ra ngoài.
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
