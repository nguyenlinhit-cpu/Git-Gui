<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này đóng vai trò như "người gác cổng và thủ kho" cho toàn bộ các thao tác làm việc với nhánh (branch)
 *   trên GitHub (xem danh sách nhánh, tạo nhánh, xóa nhánh, đổi tên nhánh, gộp nhánh, đổi nhánh mặc định).
 * - Thay vì mỗi chức năng tự kiểm tra quyền đăng nhập, kiểm tra tên nhánh hợp lệ và gọi API GitHub riêng lẻ,
 *   tất cả đều đi qua lớp BranchRepository này để dùng chung một cách làm an toàn và thống nhất.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi bởi các lớp nghiệp vụ trong cùng thư mục `App\GitHub\Branches`:
 *   `ListBranches`, `CreateBranch`, `DeleteBranch`, `MergeBranches`, `RenameBranch`, `SetDefaultBranch`.
 * - Bên dưới, lớp này ủy quyền hầu hết việc xác thực và gửi request mạng cho `App\GitHub\Repository\RepositoryAccess`,
 *   và dựa vào `GitHubApiClient`, `GitHubSessionStore`, `GitHubCliClient`, cùng `GitHubException` để báo lỗi.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Khởi tạo bộ truy cập kho chứa (`RepositoryAccess`) với client gọi API, kho lưu phiên đăng nhập và CLI (nếu có).
 * 2. Khi một chức năng nhánh cần làm việc, gọi `open()` để xác thực người dùng, tải thông tin kho chứa và kiểm tra quyền ghi.
 * 3. Kiểm tra chặt chẽ tên nhánh theo đúng luật của Git qua `validateName()` trước khi gửi lên GitHub.
 * 4. Cung cấp các hàm tiện ích `branch()`, `get()`, `write()` để đọc thông tin nhánh cụ thể hoặc gửi lệnh thay đổi lên GitHub API.
 */
namespace App\GitHub\Branches;

use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\GitHubException;

final class BranchRepository
{
    private readonly \App\GitHub\Repository\RepositoryAccess $access;

    /**
     * Chức năng: Khởi tạo đối tượng quản lý thao tác nhánh cho kho chứa GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$client`: Công cụ gửi yêu cầu HTTP tới GitHub REST API (mặc định tạo mới `GitHubApiClient`).
     *   + `$store`: Nơi đọc token đăng nhập GitHub của người dùng hiện tại (mặc định tạo mới `GitHubSessionStore`).
     *   + `$cli`: Công cụ đọc phiên đăng nhập từ `gh` CLI nếu người dùng đăng nhập qua CLI (có thể để `null`).
     * - Đầu ra: Không trả về giá trị; thiết lập sẵn thuộc tính `$this->access`.
     * Gọi đến đâu: Khởi tạo `\App\GitHub\Repository\RepositoryAccess::__construct()`.
     * Cách hoạt động:
     * - Bước 1: Nhận các công cụ kết nối GitHub (hoặc dùng bản mặc định nếu không truyền vào).
     * - Bước 2: Đóng gói chúng vào một đối tượng `RepositoryAccess` duy nhất và lưu vào `$this->access` để dùng lại cho mọi hàm khác.
     */
    public function __construct(
        GitHubApiClient $client = new GitHubApiClient(),
        GitHubSessionStore $store = new GitHubSessionStore(),
        ?GitHubCliClient $cli = null,
    ) {
        $this->access = new \App\GitHub\Repository\RepositoryAccess($client, $store, $cli);
    }

    /**
     * Chức năng: Mở phiên làm việc với một repository trên GitHub, đồng thời kiểm tra quyền đọc/ghi.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Tên tài khoản hoặc tổ chức sở hữu repository (ví dụ: `octocat`).
     *   + `$repo`: Tên repository trên GitHub.
     *   + `$write`: Đặt `true` nếu thao tác sắp làm cần quyền ghi (tạo/xóa/đổi tên nhánh...), `false` nếu chỉ xem.
     * - Đầu ra: Mảng `$scope` chứa thông tin ngữ cảnh làm việc (`path`, `token`, `metadata`, `canWrite`, `viewer`, `owner`, `repo`).
     * Gọi đến đâu: Gọi `RepositoryAccess::open()` (hàm này gọi `GET repos/{owner}/{repo}` trên GitHub API).
     * Cách hoạt động:
     * - Bước 1: Chuyển tiếp toàn bộ tham số `$owner`, `$repo`, `$write` sang `$this->access->open()`.
     * - Bước 2: `RepositoryAccess::open()` tự kiểm tra định dạng tên, lấy token đăng nhập, tải metadata kho chứa và chặn nếu cần quyền ghi mà người dùng không có quyền hoặc repo đã bị lưu trữ (archived).
     * - Bước 3: Trả về mảng `$scope` để các hàm gọi sau tái sử dụng.
     */
    public function open(string $owner, string $repo, bool $write = false): array
    {
        return $this->access->open($owner, $repo, $write);
    }

    /**
     * Chức năng: Kiểm tra tên nhánh (branch) có hợp lệ theo đúng quy tắc đặt tên ref của Git hay không.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$name` - tên nhánh người dùng nhập hoặc nhận từ yêu cầu (ví dụ: `main`, `feature/login`).
     * - Đầu ra: Trả lại chính chuỗi `$name` nếu hợp lệ; ném `GitHubException` (mã 400) nếu vi phạm bất kỳ quy tắc nào.
     * Gọi đến đâu: Ném ngoại lệ `App\GitHub\GitHubException` khi tên nhánh không hợp lệ.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra các lỗi cơ bản: tên rỗng, dài quá 1024 ký tự, chỉ có một ký tự `@`, hoặc bắt đầu bằng dấu `-` (dễ bị hiểu nhầm là cờ lệnh Git).
     * - Bước 2: Dùng regex cấm ký tự điều khiển ASCII (`\x00-\x20`, `\x7f`), khoảng trắng và các ký tự đặc biệt của Git (`~`, `^`, `:`, `?`, `*`, `[`, `\`).
     * - Bước 3: Chặn các chuỗi nguy hiểm hoặc sai luật Git như `..`, `@{`, `//`, bắt đầu/kết thúc bằng `/`, hoặc kết thúc bằng dấu chấm `.`.
     * - Bước 4: Tách tên nhánh theo dấu `/` để kiểm tra từng đoạn thư mục: không đoạn nào được bắt đầu bằng `.` hoặc kết thúc bằng `.lock`.
     * - Bước 5: Nếu vượt qua hết các bước kiểm tra, trả về nguyên vẹn `$name`.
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
     * Chức năng: Tải thông tin chi tiết của một nhánh cụ thể từ GitHub và xác minh dữ liệu trả về có đáng tin cậy không.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: Ngữ cảnh repository đã mở từ hàm `open()`.
     *   + `$name`: Tên nhánh cần lấy thông tin.
     * - Đầu ra: Mảng dữ liệu nhánh từ GitHub (gồm `name`, `commit.sha`, `protected`, ...); ném `GitHubException` (400 hoặc 502) nếu tên sai hoặc phản hồi từ GitHub bị lỗi/thiếu dữ liệu.
     * Gọi đến đâu: Gọi `self::validateName()`, `$this->get()` (đến endpoint GitHub `GET repos/{owner}/{repo}/branches/{name}`), và ném `GitHubException`.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên nhánh `$name` bằng `self::validateName()`.
     * - Bước 2: Mã hóa URL tên nhánh bằng `rawurlencode()` (để hỗ trợ cả nhánh có dấu `/` như `feature/a`) rồi gọi API `branches/{name}`.
     * - Bước 3: Kiểm tra dữ liệu GitHub trả về phải có đúng tên nhánh trùng khớp và mã commit SHA hợp lệ (chuỗi hex 40 ký tự SHA-1 hoặc 64 ký tự SHA-256).
     * - Bước 4: Nếu dữ liệu lệch hoặc thiếu, báo lỗi 502 để người dùng tải lại danh sách; ngược lại trả về mảng thông tin nhánh.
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
     * Chức năng: Gửi yêu cầu đọc dữ liệu (GET) tới một đường dẫn con thuộc repository trên GitHub API.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: Ngữ cảnh repository đã mở từ `open()`.
     *   + `$suffix`: Phần đuôi đường dẫn API (ví dụ: `branches?per_page=100&page=1`).
     * - Đầu ra: Mảng dữ liệu JSON đã giải mã do GitHub trả về.
     * Gọi đến đâu: Gọi `RepositoryAccess::get()`.
     * Cách hoạt động:
     * - Bước 1: Chuyển thẳng `$scope` và `$suffix` sang `$this->access->get()`.
     * - Bước 2: Trả về kết quả JSON đã phân tích từ GitHub.
     */
    public function get(array $scope, string $suffix): array
    {
        return $this->access->get($scope, $suffix);
    }

    /**
     * Chức năng: Gửi yêu cầu thay đổi dữ liệu (POST, PATCH, PUT, DELETE...) tới một đường dẫn con của repository trên GitHub API.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: Ngữ cảnh repository đã mở (phải có quyền ghi `canWrite`).
     *   + `$suffix`: Phần đuôi đường dẫn API (ví dụ: `git/refs`, `merges`, hoặc chuỗi rỗng `''` để sửa chính repository).
     *   + `$method`: Phương thức HTTP (`POST`, `PATCH`, `DELETE`, ...).
     *   + `$payload`: Mảng dữ liệu gửi kèm trong thân request (có thể `null` nếu không cần, ví dụ khi xóa).
     * - Đầu ra: Mảng kết quả từ `RepositoryAccess::write()` (thường chứa `status` HTTP và `data` phản hồi).
     * Gọi đến đâu: Gọi `RepositoryAccess::write()`.
     * Cách hoạt động:
     * - Bước 1: Chuyển tiếp thông tin sang `$this->access->write()`.
     * - Bước 2: `RepositoryAccess::write()` kiểm tra lại quyền ghi và trạng thái lưu trữ (archived) rồi gửi request lên GitHub.
     * - Bước 3: Trả về mảng phản hồi cho lớp gọi xử lý tiếp.
     */
    public function write(array $scope, string $suffix, string $method, ?array $payload = null): array
    {
        return $this->access->write($scope, $suffix, $method, $payload);
    }
}
