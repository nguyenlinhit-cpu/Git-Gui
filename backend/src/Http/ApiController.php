<?php

declare(strict_types=1);

namespace App\Http;

use App\CodebaseAnalysis\AnalyzeCodebaseService;
use App\CodebaseAnalysis\BuildWebExportService;
use App\CodebaseAnalysis\GetDemoCodebaseService;
use App\CodebaseAnalysis\ScanDirectoryService;
use App\Git\Blame\BlameLine;
use App\Git\Blame\ReadLineAuthors;
use App\Git\Commit\CreateCommit;
use App\Git\Diff\CompareChanges;
use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\Git\History\LogEntry;
use App\Git\History\ReadCommitHistory;
use App\Git\Identity\ConfigureGitIdentity;
use App\Git\RepositoryFiles\BrowseRepositoryFiles;
use App\Git\RepositoryFiles\RestoreRepositoryFiles;
use App\Git\RepositoryFiles\SaveRepositoryFile;
use App\Git\Setup\InitializeRepository;
use App\Git\WorkingTree\ReadWorkingTreeStatus;
use App\Git\WorkingTree\StageChanges;
use App\GitHub\AuthenticateGitHub;
use App\GitHub\ListGitHubRepositories;
use App\GitHub\ReadGitHubRepository;
use App\Machine\Directories\DirectoryBrowser;
use App\Machine\Directories\DirectoryException;
use App\Machine\Directories\PathGuard;
use App\Machine\FolderPicker\NativeFolderPicker;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Http/ApiController.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "quầy điều phối trung tâm" của toàn bộ API backend.
 *   Mỗi phương thức `public` trong lớp này tương ứng với đúng MỘT đường dẫn `/api/...`
 *   mà giao diện web (frontend) gọi tới — bao gồm đầy đủ 4 mảng lớn của ứng dụng:
 *     1. Quản lý máy cục bộ & Git cơ bản: kiểm tra Git, duyệt/chọn thư mục, `init`, cấu hình
 *        danh tính (`identity`), xem `status`, `add`, `commit`, `log`, `diff`, `blame`, duyệt/khôi phục tệp.
 *     2. Phân tích cấu trúc mã nguồn (Codebase Constellation): nạp demo, quét thư mục, phân tích
 *        đồ thị phụ thuộc và xuất gói HTML chạy offline.
 *     3. Tài khoản & kho lưu trữ GitHub: đăng nhập (PAT hoặc OAuth Device Flow), tìm kiếm khám phá,
 *        xem trang cá nhân, tạo/fork/clone/tải ZIP repo, đọc cây thư mục và nội dung tệp trên GitHub.
 *     4. Cộng tác & quản trị dự án GitHub: xem lịch sử commit/CI checks, quản lý Issues/bình luận/nhãn,
 *        quản lý cộng tác viên (collaborators), quản lý nhánh (tạo/gộp/đổi tên/xóa/đặt mặc định),
 *        xem trước và đẩy code (`push`) từ máy lên GitHub.
 *   Lớp này KHÔNG tự chạy lệnh Git hay gọi mạng trực tiếp — nó chỉ đóng vai trò "nhạc trưởng"
 *   kiểm tra yêu cầu và giao việc cho đúng class chuyên môn.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi bởi: `backend/router.php` (tra bảng `ApiController::ROUTES` rồi gọi động `$controller->{$action}()`).
 *   - Gọi tới:
 *     + `App\Http\Request`, `App\Http\HttpException` (đọc và xác thực phương thức, query, JSON body).
 *     + `App\Machine\Directories\*` (`PathGuard`, `DirectoryBrowser`, `DirectoryException`), `NativeFolderPicker`.
 *     + `App\Git\*` (`GitLocator`, `GitRunner`, `GitRepository`, và các lệnh trong `Blame`, `Commit`, `Diff`,
 *       `History`, `Identity`, `Push`, `RepositoryFiles`, `Setup`, `WorkingTree`).
 *     + `App\CodebaseAnalysis\*` (`GetDemoCodebaseService`, `ScanDirectoryService`, `AnalyzeCodebaseService`, `BuildWebExportService`).
 *     + `App\GitHub\*` (`AuthenticateGitHub`, `ListGitHubRepositories`, `ReadGitHubRepository`, `CreateGitHubRepository`,
 *       `ResolveGitHubPushTarget`, `GetGitHubRepositoryOptions`, cùng các module `Branches`, `Collaborators`,
 *       `Discovery`, `Forks`, `History`, `Issues`, `Labels`, `Repository`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Hầu hết các endpoint trong file đều tuân theo cùng một quy trình 4 bước rõ ràng:
 *     1. Xác nhận phương thức HTTP hợp lệ (`$this->request->requireMethod('GET' | 'POST')`).
 *     2. Đọc và kiểm tra các tham số đầu vào từ URL query hoặc JSON body (có thể nhờ `PathGuard` kiểm duyệt thư mục).
 *     3. Khởi tạo (hoặc tái sử dụng đối tượng đã tiêm qua constructor) service chuyên trách và gọi hàm xử lý (`run()`).
 *     4. Trả về mảng kết quả PHP để `router.php` đóng gói thành JSON (hoặc xuất tệp nhị phân với khóa `__binary`).
 * ============================================================================
 */
final class ApiController
{
    /** Bảng ánh xạ cố định: đường dẫn API (`/api/...`) => tên phương thức xử lý trong lớp này. `router.php` dùng bảng này để định tuyến. */
    public const ROUTES = [
        '/api/check' => 'check',
        '/api/explorer' => 'explorer',
        '/api/file/save' => 'saveFile',
        '/api/restore' => 'restore',
        '/api/browse' => 'browse',
        '/api/pick-folder' => 'pickFolder',
        '/api/init' => 'init',
        '/api/identity' => 'identity',
        '/api/status' => 'status',
        '/api/add' => 'add',
        '/api/commit' => 'commit',
        '/api/log' => 'log',
        '/api/diff' => 'diff',
        '/api/blame' => 'blame',
        '/api/analysis/demo' => 'analysisDemo',
        '/api/analysis/scan' => 'analysisScan',
        '/api/analysis/analyze' => 'analysisAnalyze',
        '/api/analysis/export' => 'analysisExport',
        '/api/github/status' => 'githubStatus',
        '/api/github/login' => 'githubLogin',
        '/api/github/logout' => 'githubLogout',
        '/api/github/history-options' => 'githubHistoryOptions',
        '/api/github/commit' => 'githubCommit',
        '/api/github/commit-checks' => 'githubCommitChecks',
        '/api/github/commits' => 'githubCommits',
        '/api/github/repos' => 'githubRepos',
        '/api/github/discover' => 'githubDiscover',
        '/api/github/profile' => 'githubProfile',
        '/api/github/issues' => 'githubIssues',
        '/api/github/issue' => 'githubIssue',
        '/api/github/issues/options' => 'githubIssueOptions',
        '/api/github/issues/create' => 'githubCreateIssue',
        '/api/github/issues/update' => 'githubUpdateIssue',
        '/api/github/issues/activity' => 'githubIssueActivity',
        '/api/github/issues/comment' => 'githubCreateIssueComment',
        '/api/github/issues/preview' => 'githubIssuePreview',
        '/api/github/labels' => 'githubLabels',
        '/api/github/labels/create' => 'githubCreateLabel',
        '/api/github/labels/update' => 'githubUpdateLabel',
        '/api/github/labels/delete' => 'githubDeleteLabel',
        '/api/github/collaborators' => 'githubCollaborators',
        '/api/github/collaborators/add' => 'githubAddCollaborator',
        '/api/github/collaborators/remove' => 'githubRemoveCollaborator',
        '/api/github/collaborators/invitations/cancel' => 'githubCancelCollaboratorInvitation',
        '/api/github/branches' => 'githubBranches',
        '/api/github/branches/create' => 'githubCreateBranch',
        '/api/github/branches/merge' => 'githubMergeBranches',
        '/api/github/branches/rename' => 'githubRenameBranch',
        '/api/github/branches/delete' => 'githubDeleteBranch',
        '/api/github/branches/default' => 'githubSetDefaultBranch',
        '/api/github/push-status' => 'githubPushStatus',
        '/api/github/push-preview' => 'githubPushPreview',
        '/api/github/push' => 'githubPush',
        '/api/github/create' => 'githubCreate',
        '/api/github/repo-options' => 'githubRepoOptions',
        '/api/github/fork-options' => 'githubForkOptions',
        '/api/github/forks/create' => 'githubCreateFork',
        '/api/github/forks/status' => 'githubForkStatus',
        '/api/github/repo' => 'githubRepo',
        '/api/github/file' => 'githubFile',
        '/api/github/clone' => 'githubClone',
        '/api/github/zip' => 'githubZip',
        '/api/github/device/start' => 'githubDeviceStart',
        '/api/github/device/poll' => 'githubDevicePoll',
        '/api/github/device/cancel' => 'githubDeviceCancel',
    ];

    /**
     * Chức năng: Khởi tạo `ApiController` với toàn bộ "đồ nghề" (dependencies) cần thiết cho một yêu cầu API.
     *   Các dịch vụ GitHub phía sau đều là tùy chọn (`?Class = null`) để khi chạy thật chỉ tạo lúc cần (lazy),
     *   còn khi chạy kiểm thử tự động có thể truyền vào đối tượng giả lập (mock/stub).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *     + `$request` (Request): Yêu cầu HTTP hiện tại.
     *     + `$guard` (PathGuard): Người gác cổng giới hạn thư mục được phép.
     *     + `$locator` (GitLocator): Bộ dò tìm vị trí và phiên bản chương trình `git`.
     *     + `$runner` (GitRunner): Bộ chạy lệnh `git`.
     *     + `$defaultCwd` (string): Thư mục làm việc mặc định khi giao diện chưa chọn thư mục.
     *     + `$github`, `$githubRepos`, `$githubRepoReader`, `$githubRepoCreator`, `$githubBranchRepository`,
     *       `$githubRepositoryAccess`, `$githubDiscovery`, `$githubForks`: Các dịch vụ GitHub tùy chọn.
     *   - Đầu ra: Đối tượng `ApiController` sẵn sàng thực thi bất kỳ action nào trong `ROUTES`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài; lưu toàn bộ tham số vào các thuộc tính `private readonly`.
     *
     * Cách hoạt động:
     *   - Bước 1: PHP sử dụng constructor property promotion để gán trực tiếp mọi phụ thuộc vào đối tượng.
     *
     * @param Request    $request    Yêu cầu hiện tại.
     * @param PathGuard  $guard      Người gác cổng thư mục.
     * @param GitLocator $locator    Người tìm git (để báo đường dẫn, phiên bản).
     * @param GitRunner  $runner     Người chạy lệnh git.
     * @param string     $defaultCwd Thư mục mặc định khi trang web không chọn thư mục nào.
     */
    public function __construct(
        private readonly Request $request,
        private readonly PathGuard $guard,
        private readonly GitLocator $locator,
        private readonly GitRunner $runner,
        private readonly string $defaultCwd,
        private readonly ?AuthenticateGitHub $github = null,
        private readonly ?ListGitHubRepositories $githubRepos = null,
        private readonly ?ReadGitHubRepository $githubRepoReader = null,
        private readonly ?\App\GitHub\CreateGitHubRepository $githubRepoCreator = null,
        private readonly ?\App\GitHub\Branches\BranchRepository $githubBranchRepository = null,
        private readonly ?\App\GitHub\Repository\RepositoryAccess $githubRepositoryAccess = null,
        private readonly ?\App\GitHub\Discovery\DiscoveryRepository $githubDiscovery = null,
        private readonly ?\App\GitHub\Forks\ForkRepository $githubForks = null,
    ) {
    }

    /**
     * Chức năng: Xử lý `GET /api/check` — kiểm tra tổng quát môi trường Git và thư mục hiện tại
     *   (giao diện gọi khi mới mở ứng dụng hoặc khi người dùng bấm nút "Kiểm tra").
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query tùy chọn `?cwd=<đường dẫn thư mục>`.
     *   - Đầu ra: Mảng gồm `cwd`, `isRepository`, `gitPath`, `version`, `allowedRoots`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->locator->locate()`, `$this->locator->version()`,
     *     `$this->guard->roots()`, `$this->directory()`, `$this->runner->isRepository($cwd)`.
     *   - Ném `HttpException` mã 400 (có đính kèm `$info` về Git) nếu thư mục người dùng chọn không hợp lệ.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc phương thức `GET`.
     *   - Bước 2: Thu thập thông tin chung về Git và danh sách thư mục được phép vào `$info`.
     *   - Bước 3: Kiểm duyệt thư mục hiện tại qua `$this->directory()`. Nếu thư mục bị lỗi (`DirectoryException`),
     *     vẫn giữ lại `$info` trong `HttpException` để giao diện hiển thị rằng Git vẫn hoạt động bình thường.
     *   - Bước 4: Kiểm tra thư mục có phải kho Git không (`isRepository`) rồi trả về toàn bộ kết quả.
     *
     * @return array<string, mixed>
     */
    public function check(): array
    {
        $this->request->requireMethod('GET');
        $info = [
            'gitPath' => $this->locator->locate(),
            'version' => $this->locator->version(),
            'allowedRoots' => $this->guard->roots(),
        ];

        try {
            $cwd = $this->directory();
        } catch (DirectoryException $ex) {
            // Git vẫn dùng được, chỉ thư mục được chọn là không hợp lệ nên đính kèm $info vào lỗi trả về.
            throw new HttpException($ex->getMessage(), 400, $info);
        }

        return ['cwd' => $cwd, 'isRepository' => $this->runner->isRepository($cwd)] + $info;
    }

    /**
     * Chức năng: Xử lý `GET /api/browse?path=...` — liệt kê thư mục con cho hộp thoại "Chọn thư mục…" trên web.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query tùy chọn `?path=<đường dẫn thư mục>` (không truyền = lấy danh sách thư mục gốc được phép).
     *   - Đầu ra: `['browse' => [...]]` chứa đường dẫn hiện tại, thư mục cha, danh sách thư mục con và cờ `truncated`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->request->query('path')`, và `DirectoryBrowser::list()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra yêu cầu phải là `GET`.
     *   - Bước 2: Khởi tạo `DirectoryBrowser` với `$this->guard`, gọi `list()` theo tham số `path` và bọc dưới khóa `browse`.
     *
     * @return array<string, mixed>
     */
    public function browse(): array
    {
        $this->request->requireMethod('GET');

        return ['browse' => (new DirectoryBrowser($this->guard))->list($this->request->query('path'))];
    }

    /**
     * Chức năng: Xử lý `POST /api/pick-folder` — bật hộp thoại chọn thư mục thật của hệ điều hành (Explorer/Finder/Zenity).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body tùy chọn `{"start": "<thư mục mở sẵn>"}`.
     *   - Đầu ra: `['folder' => <đường dẫn thật đã kiểm duyệt>]` hoặc `['folder' => null]` nếu người dùng bấm Hủy.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `set_time_limit(0)`, `$this->request->bodyString('start')`,
     *     `NativeFolderPicker::pick()`, `$this->guard->resolve()`.
     *   - Ném `HttpException` mã 501 (kèm `['unsupported' => true]`) nếu OS/môi trường không hỗ trợ hộp thoại,
     *     hoặc mã 500 nếu gặp lỗi khởi chạy khác.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST` và tắt giới hạn thời gian chạy PHP (`set_time_limit(0)`) vì người dùng có thể mở hộp thoại rất lâu.
     *   - Bước 2: Gọi `NativeFolderPicker::pick($start)`. Nếu có `\RuntimeException`, chuyển đổi mã `UNSUPPORTED_CODE` thành HTTP 501.
     *   - Bước 3: Nếu người dùng bấm Hủy (`$folder === null`) -> trả `['folder' => null]`.
     *   - Bước 4: Đưa đường dẫn vừa chọn qua `$this->guard->resolve()` để đảm bảo nằm trong vùng cho phép rồi trả về.
     *
     * @return array<string, mixed>
     */
    public function pickFolder(): array
    {
        $this->request->requireMethod('POST');
        // Tắt giới hạn thời gian thực thi PHP vì không thể đoán người dùng mất bao lâu để chọn thư mục.
        set_time_limit(0);
        $start = $this->request->bodyString('start');

        try {
            $folder = (new NativeFolderPicker())->pick($start);
        } catch (\RuntimeException $ex) {
            if ($ex->getCode() === NativeFolderPicker::UNSUPPORTED_CODE) {
                throw new HttpException($ex->getMessage(), 501, ['unsupported' => true]);
            }

            throw new HttpException($ex->getMessage(), 500);
        }

        if ($folder === null) {
            return ['folder' => null];
        }

        return ['folder' => $this->guard->resolve($folder)];
    }

    /**
     * Chức năng: Xử lý `POST /api/init` — khởi tạo kho lưu trữ Git mới (`git init`) trong thư mục đang chọn,
     *   có tùy chọn tự động đưa toàn bộ tệp hiện có vào khu chờ commit (`git add`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `cwd` (tùy chọn), `initialBranch` (mặc định `'main'`), `addAll` (bool).
     *   - Đầu ra: `['init' => ['path' => ...]]` (và thêm khóa `'add'` báo danh sách file đã stage hoặc lỗi bước add nếu bật `addAll`).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->directory()`, `InitializeRepository::run()` hoặc `runWithAddAll()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST`, xác thực thư mục qua `$this->directory()`, lấy tên nhánh khởi tạo (mặc định `'main'`).
     *   - Bước 2: Nếu `addAll` là `false` -> chỉ chạy `InitializeRepository::run()` rồi trả đường dẫn repo mới.
     *   - Bước 3: Nếu `addAll` là `true` -> chạy `runWithAddAll()`. Nếu bước add gặp lỗi thì repo vẫn được tạo thành công,
     *     API trả cả đường dẫn repo lẫn chi tiết lỗi của riêng bước `add`.
     *
     * @return array<string, mixed>
     */
    public function init(): array
    {
        $this->request->requireMethod('POST');
        $dir = $this->directory();
        $branch = $this->request->bodyString('initialBranch') ?? 'main';
        $command = new InitializeRepository($this->runner);

        if (!$this->request->bodyBool('addAll')) {
            return ['init' => ['path' => $command->run($dir, $branch)->path]];
        }

        $result = $command->runWithAddAll($dir, $branch);
        $error = $result['addError'];

        return [
            'init' => ['path' => $result['repository']->path],
            'add' => $error === null
                ? ['staged' => $result['staged']]
                : ['error' => $error->getMessage(), 'stderr' => $error->stderr !== '' ? $error->stderr : null],
        ];
    }

    /**
     * Chức năng: Xử lý `/api/identity` (hỗ trợ cả `GET` và `POST`) — xem hoặc cập nhật tên và email tác giả Git (`user.name`, `user.email`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *     + Với `GET`: Query tùy chọn `?cwd=<thư mục>` (có `cwd` = xem danh tính áp dụng thực tế cho repo đó; không có = xem cấu hình toàn máy).
     *     + Với `POST`: JSON body `{"name": "...", "email": "..."}` để lưu cấu hình toàn máy (`--global`).
     *   - Đầu ra: `['identity' => [...]]` chứa tên, email và trạng thái đã cấu hình hay chưa.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET', 'POST')`, `ConfigureGitIdentity::setGlobal()`, `ConfigureGitIdentity::get()`, `$this->guard->resolve()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Chấp nhận `GET` hoặc `POST`, tạo đối tượng `ConfigureGitIdentity`.
     *   - Bước 2: Nếu là `POST` -> đọc `name` và `email` từ body và lưu toàn máy qua `setGlobal()`.
     *   - Bước 3: Nếu là `GET` -> đọc `cwd` từ query (nếu có thì kiểm duyệt qua `PathGuard::resolve()`) rồi gọi `get()`.
     *
     * @return array<string, mixed>
     */
    public function identity(): array
    {
        $this->request->requireMethod('GET', 'POST');
        $identity = new ConfigureGitIdentity($this->runner);

        if ($this->request->method() === 'POST') {
            return ['identity' => $identity->setGlobal(
                $this->request->bodyString('name') ?? '',
                $this->request->bodyString('email') ?? '',
            )];
        }

        $cwd = $this->request->query('cwd');

        return ['identity' => $identity->get($cwd === null ? null : $this->guard->resolve($cwd))];
    }

    /**
     * Chức năng: Xử lý `GET /api/status` — đọc tình trạng hiện tại của kho Git (nhánh đang đứng, số commit đi trước/sau,
     *   danh sách tệp đã stage, chưa stage, tệp mới untracked, và tệp đang xung đột).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?cwd=<thư mục repo>`.
     *   - Đầu ra: `['status' => [...]]` (mảng kết quả từ `ReadWorkingTreeStatus::run()->toArray()`).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->repository()`, `ReadWorkingTreeStatus::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Mở đối tượng kho Git qua `$this->repository()` và chạy `ReadWorkingTreeStatus` rồi chuyển sang mảng trả về.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $this->request->requireMethod('GET');

        return ['status' => (new ReadWorkingTreeStatus($this->repository()))->run()->toArray()];
    }

    /**
     * Chức năng: Xử lý `POST /api/add` — đưa các thay đổi vào khu vực chờ commit (staging area / `git add`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `cwd` (tùy chọn), `paths` (danh sách đường dẫn file), `all` (bool: add tất cả),
     *     `update` (bool: chỉ add file đã được theo dõi).
     *   - Đầu ra: `['add' => [...]]` chứa kết quả stage từ `StageChanges::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->repository()`, `StageChanges::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra phương thức `POST`.
     *   - Bước 2: Lấy repo hiện tại, đọc `paths`, `all`, `update` từ JSON body và giao cho `StageChanges` thực thi.
     *
     * @return array<string, mixed>
     */
    public function add(): array
    {
        $this->request->requireMethod('POST');

        return ['add' => (new StageChanges($this->repository()))->run(
            $this->request->bodyStringList('paths'),
            $this->request->bodyBool('all'),
            $this->request->bodyBool('update'),
        )];
    }

    /**
     * Chức năng: Xử lý `POST /api/commit` — tạo một bản lưu lịch sử mới (`git commit`) từ các thay đổi đã stage.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `cwd`, `message` (lời ghi chú commit), `amend` (sửa commit gần nhất),
     *     `allowEmpty` (cho phép commit rỗng), `all` (tự động stage file đã theo dõi trước khi commit).
     *   - Đầu ra: `['commit' => [...]]` chứa mã hash, tiêu đề, thông tin commit vừa tạo.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->repository()`, `CreateCommit::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `message` và 3 cờ tùy chọn từ body, gọi `CreateCommit::run()->toArray()` và trả về dưới khóa `commit`.
     *
     * @return array<string, mixed>
     */
    public function commit(): array
    {
        $this->request->requireMethod('POST');

        return ['commit' => (new CreateCommit($this->repository()))->run(
            $this->request->bodyString('message') ?? '',
            $this->request->bodyBool('amend'),
            $this->request->bodyBool('allowEmpty'),
            $this->request->bodyBool('all'),
        )->toArray()];
    }

    /**
     * Chức năng: Xử lý `GET /api/log` — đọc lịch sử các commit của kho Git theo từng trang.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `cwd`, `limit` (số commit mỗi trang, mặc định 20), `skip` (số commit bỏ qua, mặc định 0),
     *     `revision` (nhánh/commit bắt đầu, tùy chọn), `path` (chỉ lọc commit chạm tới file/thư mục này, tùy chọn).
     *   - Đầu ra: `['commits' => [...]]` — danh sách các commit đã chuyển sang mảng bằng `LogEntry::toArray()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->repository()`, `ReadCommitHistory::run()`, `LogEntry::toArray()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Đọc các tham số phân trang và bộ lọc từ query, gọi `ReadCommitHistory::run()`.
     *   - Bước 3: Ánh xạ từng đối tượng `LogEntry` sang mảng JSON-friendly và trả về.
     *
     * @return array<string, mixed>
     */
    public function log(): array
    {
        $this->request->requireMethod('GET');
        $entries = (new ReadCommitHistory($this->repository()))->run(
            $this->request->queryInt('limit', 20),
            $this->request->queryInt('skip', 0),
            $this->request->query('revision'),
            $this->request->query('path'),
        );

        return ['commits' => array_map(static fn (LogEntry $entry): array => $entry->toArray(), $entries)];
    }

    /**
     * Chức năng: Xử lý `GET /api/diff` — so sánh và xem chi tiết những dòng thêm/xóa trong mã nguồn (`git diff`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `cwd`, `mode` (`worktree` = chưa stage [mặc định], `staged` = đã stage,
     *     `commit` = xem 1 commit `to`, `commits` = so sánh giữa 2 mốc `from` và `to`), `from`, `to`, `path` (lọc 1 file).
     *   - Đầu ra: `['diff' => [...]]` chứa cấu trúc tệp và các đoạn thay đổi (hunks) để giao diện tô màu xanh/đỏ.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->repository()`, `CompareChanges::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Đọc `mode`, `from`, `to`, `path` từ query và gọi `CompareChanges::run()->toArray()`.
     *
     * @return array<string, mixed>
     */
    public function diff(): array
    {
        $this->request->requireMethod('GET');

        return ['diff' => (new CompareChanges($this->repository()))->run(
            $this->request->query('mode') ?? 'worktree',
            $this->request->query('from'),
            $this->request->query('to'),
            $this->request->query('path'),
        )->toArray()];
    }

    /**
     * Chức năng: Xử lý `GET /api/blame` — tra cứu từng dòng trong một tệp xem ai đã viết, vào thời điểm và commit nào (`git blame`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `cwd`, `file` (bắt buộc), `lineStart`/`lineEnd` (khoảng dòng cần xem, tùy chọn),
     *     `revision` (mốc commit cần xem, tùy chọn).
     *   - Đầu ra: `['lines' => [...]]` — danh sách thông tin tác giả của từng dòng (`BlameLine::toArray()`).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->repository()`, `ReadLineAuthors::run()`, `BlameLine::toArray()`.
     *   - Ném `HttpException` (400) nếu thiếu tham số `file`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET` và đảm bảo tham số `file` không rỗng.
     *   - Bước 2: Gọi `ReadLineAuthors::run()` với khoảng dòng và mốc revision (nếu có).
     *   - Bước 3: Chuyển từng `BlameLine` sang mảng và trả về dưới khóa `lines`.
     *
     * @return array<string, mixed>
     */
    public function blame(): array
    {
        $this->request->requireMethod('GET');
        $file = $this->request->query('file');
        if ($file === null) {
            throw new HttpException('Thiếu tham số file.');
        }

        $lines = (new ReadLineAuthors($this->repository()))->run(
            $file,
            $this->request->queryIntOrNull('lineStart'),
            $this->request->queryIntOrNull('lineEnd'),
            $this->request->query('revision'),
        );

        return ['lines' => array_map(static fn (BlameLine $line): array => $line->toArray(), $lines)];
    }

    /**
     * Chức năng: Xử lý `GET /api/explorer` — duyệt cây tệp và xem nội dung tệp trong kho Git cục bộ,
     *   hoặc lấy danh sách các tệp đang được Git theo dõi (tracked) phục vụ tính năng khôi phục.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `cwd`, `tracked` (nếu bằng `'1'` sẽ trả danh sách file tracked), `file` (đường dẫn file muốn đọc nội dung).
     *   - Đầu ra: `['files' => [...]]` (khi `tracked=1`) hoặc mảng cây tệp/nội dung tệp từ `BrowseRepositoryFiles::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->repository()`,
     *     `RestoreRepositoryFiles::listTrackedFiles()` hoặc `BrowseRepositoryFiles::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Nếu query có `tracked=1` -> trả danh sách tệp đang theo dõi qua `RestoreRepositoryFiles::listTrackedFiles()`.
     *   - Bước 3: Ngược lại -> chạy `BrowseRepositoryFiles::run()` với tham số `file` (nếu có) để trả cây thư mục/nội dung file.
     */
    public function explorer(): array
    {
        $this->request->requireMethod('GET');

        if ($this->request->query('tracked') === '1') {
            return ['files' => (new RestoreRepositoryFiles($this->repository()))->listTrackedFiles()];
        }

        return (new BrowseRepositoryFiles($this->repository()))->run($this->request->query('file'));
    }

    /**
     * Xử lý `POST /api/file/save` — lưu nội dung văn bản đã chỉnh sửa cho một tệp trong Explorer.
     *
     * @return array<string, mixed>
     */
    public function saveFile(): array
    {
        $this->request->requireMethod('POST');
        if (trim($this->request->cwd() ?? '') === '') {
            throw new HttpException('Cần chọn thư mục repo trước khi lưu tệp.');
        }
        $file = $this->request->bodyString('file');
        if ($file === null || trim($file) === '') {
            throw new HttpException('Thiếu tham số file.');
        }
        $content = $this->request->bodyString('content');
        if ($content === null) {
            throw new HttpException('Thiếu tham số content.');
        }

        return (new SaveRepositoryFile($this->repository()))->run($file, $content);
    }

    /**
     * Chức năng: Xử lý `POST /api/restore` — khôi phục tệp (một tệp, nhiều tệp, hoặc toàn bộ repo) về trạng thái của một commit cũ.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `cwd` (bắt buộc không rỗng để tránh khôi phục nhầm thư mục mặc định),
     *     `scope` (phạm vi khôi phục: toàn bộ / 1 file / `files`), `hash` (mã commit đích),
     *     `file` (tên 1 tệp), `files` (danh sách nhiều tệp khi `scope === 'files'`).
     *   - Đầu ra: Mảng rỗng `[]` (khi thành công `router.php` sẽ gửi `{"ok": true}`).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->request->cwd()`, `$this->repository()`, `RestoreRepositoryFiles::run()`.
     *   - Ném `HttpException` (400) nếu người dùng chưa chọn thư mục repo (`cwd` trống).
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST` và kiểm tra an toàn: `cwd` phải được truyền tường minh (không dùng thư mục chạy server mặc định cho thao tác ghi đè file).
     *   - Bước 2: Đọc `scope`, `hash`, `file`, và danh sách `files` (nếu `scope === 'files'`).
     *   - Bước 3: Gọi `RestoreRepositoryFiles::run()` thực hiện khôi phục rồi trả `[]`.
     */
    public function restore(): array
    {
        $this->request->requireMethod('POST');
        // Bắt buộc người dùng chỉ định rõ cwd cho thao tác khôi phục để tránh vô tình ghi đè thư mục gốc chạy server.
        if (trim($this->request->cwd() ?? '') === '') {
            throw new HttpException('Cần chọn thư mục repo trước khi khôi phục.');
        }
        $scope = $this->request->bodyString('scope') ?? '';
        (new RestoreRepositoryFiles($this->repository()))->run(
            $scope,
            $this->request->bodyString('hash') ?? '',
            $this->request->bodyString('file'),
            $scope === 'files' ? $this->request->bodyStringList('files') : [],
        );

        return [];
    }

    /**
     * Chức năng: Xử lý `GET /api/analysis/demo` — trả về đồ thị cấu trúc của một dự án mẫu
     *   để người dùng trải nghiệm ngay tính năng trực quan hóa mã nguồn (Codebase Constellation).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không cần tham số.
     *   - Đầu ra: `['graph' => [...]]` chứa các nút (file/folder/symbol) và cạnh phụ thuộc của dự án mẫu.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `GetDemoCodebaseService::getFiles()`,
     *     và `AnalyzeCodebaseService::analyze()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Lấy bộ tệp mã nguồn mẫu từ `GetDemoCodebaseService`, phân tích thành đồ thị với tên `'demo-php-web'` và trả về.
     *
     * @return array<string, mixed>
     */
    public function analysisDemo(): array
    {
        $this->request->requireMethod('GET');
        $files = (new GetDemoCodebaseService())->getFiles();

        return ['graph' => (new AnalyzeCodebaseService())->analyze($files, 'demo-php-web')];
    }

    /**
     * Chức năng: Xử lý `GET /api/analysis/scan?dir=...` — quét toàn bộ tệp mã nguồn của một thư mục trên máy
     *   và phân tích thành đồ thị cấu trúc cho tính năng Codebase Constellation.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?dir=<đường dẫn>` (hoặc dự phòng `?cwd=<đường dẫn>`).
     *   - Đầu ra: Mảng gồm `projectName`, `rootDir`, `extraFolders`, `truncated` (có bị cắt bớt do quá nhiều tệp không) và `graph`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->guard->resolve()`,
     *     `ScanDirectoryService::scan()`, `AnalyzeCodebaseService::analyze()`.
     *   - Ném `HttpException` (400) nếu thiếu cả `dir` lẫn `cwd`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`, lấy đường dẫn từ `dir` hoặc `cwd`; nếu thiếu -> ném lỗi 400.
     *   - Bước 2: Kiểm duyệt đường dẫn qua `$this->guard->resolve()` để đảm bảo an toàn.
     *   - Bước 3: Quét thư mục bằng `ScanDirectoryService`, sau đó phân tích danh sách tệp bằng `AnalyzeCodebaseService` rồi trả kết quả.
     *
     * @return array<string, mixed>
     */
    public function analysisScan(): array
    {
        $this->request->requireMethod('GET');
        $dir = $this->request->query('dir') ?? $this->request->query('cwd');
        if ($dir === null) {
            throw new HttpException('Thiếu tham số dir.', 400);
        }

        $resolved = $this->guard->resolve($dir);
        $scanned = (new ScanDirectoryService())->scan($resolved);
        $graph = (new AnalyzeCodebaseService())->analyze(
            $scanned['files'],
            $scanned['projectName'],
            $scanned['folders'],
        );

        return [
            'projectName' => $scanned['projectName'],
            'rootDir' => $scanned['rootDir'],
            'extraFolders' => $scanned['folders'],
            'truncated' => $scanned['truncated'],
            'graph' => $graph,
        ];
    }

    /**
     * Chức năng: Xử lý `POST /api/analysis/analyze` — phân tích danh sách tệp mã nguồn do trình duyệt gửi lên
     *   (dùng khi người dùng kéo-thả hoặc chọn thư mục trực tiếp trên trình duyệt).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body tối đa 32 MB gồm `files` (danh sách tệp + nội dung), `projectName`, `extraFolders`.
     *   - Đầu ra: `['graph' => [...]]` — đồ thị cấu trúc mã nguồn đã phân tích.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->analysisPayload()`, `AnalyzeCodebaseService::analyze()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `POST`.
     *   - Bước 2: Trích và kiểm tra payload qua `$this->analysisPayload()`, chạy `AnalyzeCodebaseService::analyze()` rồi trả về.
     *
     * @return array<string, mixed>
     */
    public function analysisAnalyze(): array
    {
        $this->request->requireMethod('POST');
        [$files, $projectName, $extraFolders] = $this->analysisPayload();

        return ['graph' => (new AnalyzeCodebaseService())->analyze($files, $projectName, $extraFolders)];
    }

    /**
     * Chức năng: Xử lý `POST /api/analysis/export` — phân tích mã nguồn và đóng gói thành bộ tệp web chạy offline
     *   (gồm bản HTML đơn lẻ và bộ tách rời HTML + CSS + JS) để người dùng tải về chia sẻ/xem lại.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body tối đa 32 MB giống `/api/analysis/analyze` (`files`, `projectName`, `extraFolders`).
     *   - Đầu ra: Mảng chứa nội dung các tệp xuất ra từ `BuildWebExportService::build()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->analysisPayload()`,
     *     `AnalyzeCodebaseService::analyze()`, `BuildWebExportService::build()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST` và đọc payload qua `$this->analysisPayload()`.
     *   - Bước 2: Phân tích thành `$graph`, sau đó đưa `$graph` cho `BuildWebExportService::build()` dựng gói web offline.
     *
     * @return array<string, mixed>
     */
    public function analysisExport(): array
    {
        $this->request->requireMethod('POST');
        [$files, $projectName, $extraFolders] = $this->analysisPayload();
        $graph = (new AnalyzeCodebaseService())->analyze($files, $projectName, $extraFolders);

        return (new BuildWebExportService())->build($graph);
    }

    /**
     * Chức năng: Hàm phụ trợ nội bộ dùng chung cho `/api/analysis/analyze` và `/api/analysis/export`
     *   để đọc và xác thực dữ liệu đầu vào (cho phép dung lượng lớn tới 32 MB).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Đọc JSON body từ `$this->request->json(Request::MAX_ANALYSIS_BODY)`.
     *   - Đầu ra: Bộ 3 giá trị `[$files, $projectName, $extraFolders]`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->json(Request::MAX_ANALYSIS_BODY)`, `array_is_list()`.
     *   - Ném `HttpException` (400) nếu thiếu hoặc sai định dạng danh sách `files`.
     *
     * Cách hoạt động:
     *   - Bước 1: Giải mã body với giới hạn `MAX_ANALYSIS_BODY` (32 MB).
     *   - Bước 2: Kiểm tra bắt buộc `files` phải là một danh sách (list array); sai -> ném lỗi 400.
     *   - Bước 3: Lấy `projectName` (mặc định `'project'` nếu rỗng/thiếu) và lọc `extraFolders` chỉ giữ phần tử chuỗi.
     *   - Bước 4: Trả về bộ 3 `[files, projectName, extraFolders]`.
     *
     * @return array{0: list<array<string, mixed>>, 1: string, 2: list<string>}
     */
    private function analysisPayload(): array
    {
        $body = $this->request->json(Request::MAX_ANALYSIS_BODY);
        if (!isset($body['files']) || !is_array($body['files']) || !array_is_list($body['files'])) {
            throw new HttpException('Thiếu danh sách files hợp lệ.', 400);
        }

        $projectName = isset($body['projectName']) && is_string($body['projectName']) && $body['projectName'] !== ''
            ? $body['projectName']
            : 'project';
        $extraFolders = [];
        if (isset($body['extraFolders']) && is_array($body['extraFolders'])) {
            foreach ($body['extraFolders'] as $folder) {
                if (is_string($folder)) {
                    $extraFolders[] = $folder;
                }
            }
        }

        return [$body['files'], $projectName, $extraFolders];
    }

    /**
     * Chức năng: Xử lý `GET /api/github/status` — kiểm tra người dùng hiện đã đăng nhập GitHub hay chưa,
     *   và nếu có thì trả về thông tin tài khoản đang kết nối.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: `['github' => [...]]` chứa trạng thái đăng nhập, thông tin user/avatar, và cấu hình OAuth.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->githubAuth()->status()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Gọi `AuthenticateGitHub::status()` và bọc kết quả dưới khóa `github`.
     *
     * @return array<string, mixed>
     */
    public function githubStatus(): array
    {
        $this->request->requireMethod('GET');

        return ['github' => $this->githubAuth()->status()];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/login` — đăng nhập GitHub bằng Personal Access Token (PAT),
     *   tùy chọn đồng bộ luôn tên/email Git toàn máy theo tài khoản GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `token` (chuỗi PAT GitHub) và `syncIdentity` (bool).
     *   - Đầu ra: `['github' => [...]]` — trạng thái phiên đăng nhập vừa tạo.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `ConfigureGitIdentity` (nếu bật `syncIdentity`),
     *     và `$this->githubAuth()->login()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST`, đọc `token` và cờ `syncIdentity`.
     *   - Bước 2: Nếu `syncIdentity` bật, khởi tạo `ConfigureGitIdentity` để đồng bộ `user.name`/`user.email`.
     *   - Bước 3: Giao cho `AuthenticateGitHub::login()` xác thực token với GitHub, lưu phiên cục bộ và trả kết quả.
     *
     * @return array<string, mixed>
     */
    public function githubLogin(): array
    {
        $this->request->requireMethod('POST');
        $token = $this->request->bodyString('token') ?? '';
        $syncIdentity = $this->request->bodyBool('syncIdentity');
        $identity = $syncIdentity ? new ConfigureGitIdentity($this->runner) : null;

        return ['github' => $this->githubAuth()->login($token, $syncIdentity, $identity)];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/logout` — đăng xuất tài khoản GitHub và xóa tệp phiên đăng nhập lưu cục bộ.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không yêu cầu tham số body.
     *   - Đầu ra: `['github' => [...]]` — trạng thái đã đăng xuất.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->githubAuth()->logout()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `POST`.
     *   - Bước 2: Gọi `AuthenticateGitHub::logout()` xóa token cục bộ và trả về trạng thái mới.
     *
     * @return array<string, mixed>
     */
    public function githubLogout(): array
    {
        $this->request->requireMethod('POST');

        return ['github' => $this->githubAuth()->logout()];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/device/start` — khởi tạo quy trình đăng nhập GitHub qua trình duyệt
     *   (OAuth Device Flow: cấp mã xác nhận `user_code` và đường dẫn mở trang GitHub để bấm phê duyệt).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `clientId` (tùy chọn nếu người dùng tự nhập) và `syncIdentity` (bool).
     *   - Đầu ra: `['device' => [...]]` chứa mã xác nhận, đường dẫn xác thực và khoảng thời gian chờ poll.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->githubAuth()->startDeviceLogin()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST`, đọc `clientId` và `syncIdentity`.
     *   - Bước 2: Gọi `AuthenticateGitHub::startDeviceLogin()` yêu cầu GitHub cấp mã thiết bị và trả về giao diện.
     *
     * @return array<string, mixed>
     */
    public function githubDeviceStart(): array
    {
        $this->request->requireMethod('POST');
        $clientId = $this->request->bodyString('clientId');
        $syncIdentity = $this->request->bodyBool('syncIdentity');

        return ['device' => $this->githubAuth()->startDeviceLogin($clientId, $syncIdentity)];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/device/poll` — hỏi định kỳ máy chủ GitHub xem người dùng
     *   đã nhập mã và bấm "Authorize" trên trình duyệt xong chưa.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không yêu cầu tham số body (dùng trạng thái phiên chờ đã lưu cục bộ).
     *   - Đầu ra: Mảng báo trạng thái chờ (`pending`/`slow_down`/`expired`) hoặc hoàn tất đăng nhập kèm thông tin tài khoản.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `ConfigureGitIdentity`, `$this->githubAuth()->pollDeviceLogin()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `POST`.
     *   - Bước 2: Gọi `pollDeviceLogin()`, truyền sẵn `ConfigureGitIdentity` để nếu phiên có bật đồng bộ danh tính thì tự cập nhật Git config.
     *
     * @return array<string, mixed>
     */
    public function githubDevicePoll(): array
    {
        $this->request->requireMethod('POST');

        return $this->githubAuth()->pollDeviceLogin(new ConfigureGitIdentity($this->runner));
    }

    /**
     * Chức năng: Xử lý `POST /api/github/device/cancel` — hủy bỏ phiên chờ xác nhận đăng nhập trình duyệt đang chạy dở.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không yêu cầu tham số.
     *   - Đầu ra: Mảng xác nhận đã dọn sạch trạng thái Device Flow cục bộ.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->githubAuth()->cancelDeviceLogin()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `POST` và gọi `AuthenticateGitHub::cancelDeviceLogin()`.
     *
     * @return array<string, mixed>
     */
    public function githubDeviceCancel(): array
    {
        $this->request->requireMethod('POST');

        return $this->githubAuth()->cancelDeviceLogin();
    }

    /**
     * Chức năng: Xử lý `GET /api/github/repos` — lấy danh sách các kho lưu trữ (repository) thuộc tài khoản GitHub đang đăng nhập.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (dùng token tài khoản đang đăng nhập).
     *   - Đầu ra: `['repos' => [...]]` — danh sách repository kèm thông tin nhánh mặc định, quyền riêng tư, mô tả, sao...
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `ListGitHubRepositories::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Dùng `$this->githubRepos` (nếu đã tiêm) hoặc tạo mới `ListGitHubRepositories`, gọi `run()` và bọc dưới khóa `repos`.
     *
     * @return array<string, mixed>
     */
    public function githubRepos(): array
    {
        $this->request->requireMethod('GET');
        $service = $this->githubRepos ?? new ListGitHubRepositories();

        return ['repos' => $service->run()];
    }

    /**
     * Chức năng: Xử lý `GET /api/github/discover?q=...` — tìm kiếm kho lưu trữ và tài khoản công khai trên GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?q=<từ khóa tìm kiếm>`.
     *   - Đầu ra: Mảng kết quả tìm kiếm (repositories/users) từ `SearchGitHub::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\Discovery\SearchGitHub::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Đọc từ khóa `q` từ query và gọi `SearchGitHub` với `DiscoveryRepository`.
     */
    public function githubDiscover(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Discovery\SearchGitHub($this->githubDiscovery ?? new \App\GitHub\Discovery\DiscoveryRepository()))->run($this->request->query('q') ?? '');
    }

    /**
     * Chức năng: Xử lý `GET /api/github/fork-options?owner=...&repo=...` — lấy các tùy chọn sẵn có trước khi tạo Fork
     *   (danh sách tài khoản/tổ chức đích có thể chứa bản fork, tên gợi ý, nhánh mặc định).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=<chủ repo gốc>&repo=<tên repo gốc>`.
     *   - Đầu ra: Mảng thông tin tùy chọn fork từ `GetForkOptions::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\Forks\GetForkOptions::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Đọc `owner`, `repo` từ query và giao cho `GetForkOptions` truy vấn GitHub.
     */
    public function githubForkOptions(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Forks\GetForkOptions($this->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run($this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    /**
     * Chức năng: Xử lý `POST /api/github/forks/create` — tạo một bản sao độc lập (Fork) của một repo GitHub
     *   về tài khoản cá nhân hoặc tổ chức đích.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo` (repo gốc), `destination` (nơi nhận fork), `name` (tên repo mới),
     *     `description` (mô tả), `defaultBranchOnly` (chỉ sao chép nhánh mặc định hay toàn bộ nhánh).
     *   - Đầu ra: Mảng thông tin repo fork vừa khởi tạo (kèm ID để giao diện theo dõi tiến độ tạo).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Forks\CreateFork::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST`.
     *   - Bước 2: Đọc đầy đủ 6 tham số từ JSON body và giao cho `CreateFork::run()` gọi GitHub API tạo fork.
     */
    public function githubCreateFork(): array
    {
        $this->request->requireMethod('POST');
        return (new \App\GitHub\Forks\CreateFork($this->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('destination') ?? '',
            $this->request->bodyString('name') ?? '', $this->request->bodyString('description') ?? '', $this->request->bodyBool('defaultBranchOnly'));
    }

    /**
     * Chức năng: Xử lý `GET /api/github/forks/status` — kiểm tra xem bản Fork vừa tạo trên GitHub đã hoàn tất sao chép chưa
     *   (vì GitHub xử lý fork bất đồng bộ ở nền).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `id` (số nguyên dương tối đa 15 chữ số), `owner`, `repo`, `destination`, `name`.
     *   - Đầu ra: Mảng trạng thái sẵn sàng của repo fork từ `GetForkStatus::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `ctype_digit()`, `\App\GitHub\Forks\GetForkStatus::run()`.
     *   - Ném `HttpException` (400) nếu `id` không phải chuỗi chữ số hợp lệ hoặc dài quá 15 ký tự.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET` và xác thực `id` chỉ gồm chữ số (tránh lỗi tràn số hoặc dữ liệu rác).
     *   - Bước 2: Gọi `GetForkStatus::run()` để kiểm tra tiến độ fork trên GitHub.
     */
    public function githubForkStatus(): array
    {
        $this->request->requireMethod('GET');
        $id = $this->request->query('id') ?? '';
        if (!ctype_digit($id) || strlen($id) > 15) throw new HttpException('ID fork không hợp lệ.', 400);
        return (new \App\GitHub\Forks\GetForkStatus($this->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', $this->request->query('destination') ?? '', $this->request->query('name') ?? '', (int) $id);
    }

    /**
     * Chức năng: Xử lý `GET /api/github/profile?login=...&page=...` — xem hồ sơ công khai và danh sách kho lưu trữ
     *   theo trang của một người dùng hoặc tổ chức GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?login=<tên tài khoản>&page=<số trang, mặc định 1>`.
     *   - Đầu ra: Mảng thông tin hồ sơ (avatar, bio, số follower...) và danh sách repo của trang đó.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `ctype_digit()`, `\App\GitHub\Discovery\GetProfile::run()`.
     *   - Ném `HttpException` (400) nếu `page` không phải số nguyên dương hợp lệ.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET` và xác thực `page` chỉ gồm chữ số và không dài quá 5 ký tự.
     *   - Bước 2: Gọi `GetProfile::run()` theo `login` và `(int) $page`.
     */
    public function githubProfile(): array
    {
        $this->request->requireMethod('GET');
        $page = $this->request->query('page') ?? '1';
        if (!ctype_digit($page) || strlen($page) > 5) throw new HttpException('Trang danh sách repo không hợp lệ.', 400);
        return (new \App\GitHub\Discovery\GetProfile($this->githubDiscovery ?? new \App\GitHub\Discovery\DiscoveryRepository()))->run($this->request->query('login') ?? '', (int) $page);
    }

    /**
     * Chức năng: Xử lý `GET /api/github/push-status` — đọc nhanh trạng thái so sánh giữa repo cục bộ và GitHub
     *   (không fetch mạng nặng, chỉ đọc trạng thái hiện có và danh sách chọn nhánh/file chuẩn bị đẩy).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `cwd`, `owner`, `repo`, `branch` (nhánh đích tùy chọn).
     *   - Đầu ra: `['preview' => [...]]` chứa thông tin nhánh cục bộ, nhánh đích và thay đổi cần đẩy.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->repository()`,
     *     `\App\GitHub\ResolveGitHubPushTarget::run()`, `\App\Git\Push\ReadPushPreview::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET` và mở repo cục bộ qua `$this->repository()`.
     *   - Bước 2: Xác định URL và tên remote đích qua `ResolveGitHubPushTarget` (không yêu cầu tạo môi trường xác thực ghi).
     *   - Bước 3: Chạy `ReadPushPreview` (với `selection: true`) để trả bản tóm tắt trạng thái push.
     */
    public function githubPushStatus(): array
    {
        $this->request->requireMethod('GET');
        $repository = $this->repository();
        $target = (new \App\GitHub\ResolveGitHubPushTarget())->run($repository, $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', false);
        return ['preview' => (new \App\Git\Push\ReadPushPreview($repository))->run($target['url'], $target['remote'], $this->request->query('branch'), selection: true)];
    }

    /**
     * Chức năng: Hàm phụ trợ nội bộ tạo đối tượng `CollaboratorRepository` dùng chung cho các API quản lý cộng tác viên.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (dùng `$this->githubRepositoryAccess` nếu đã tiêm, không thì tạo mới).
     *   - Đầu ra: Đối tượng `\App\GitHub\Collaborators\CollaboratorRepository`.
     *
     * Gọi đến đâu:
     *   - Khởi tạo `\App\GitHub\Collaborators\CollaboratorRepository` và (nếu cần) `\App\GitHub\Repository\RepositoryAccess`.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy `$this->githubRepositoryAccess ?? new RepositoryAccess()` truyền vào constructor `CollaboratorRepository`.
     */
    private function collaboratorRepository(): \App\GitHub\Collaborators\CollaboratorRepository
    {
        return new \App\GitHub\Collaborators\CollaboratorRepository($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    /**
     * Chức năng: Xử lý `GET /api/github/collaborators` — liệt kê danh sách cộng tác viên hiện tại và các lời mời đang chờ
     *   của một kho lưu trữ GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=<chủ repo>&repo=<tên repo>`.
     *   - Đầu ra: Mảng chứa danh sách cộng tác viên và lời mời đang chờ từ `ListCollaborators::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->collaboratorRepository()`,
     *     `\App\GitHub\Collaborators\ListCollaborators::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Đọc `owner`, `repo` từ query rồi gọi `ListCollaborators::run()`.
     */
    public function githubCollaborators(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Collaborators\ListCollaborators($this->collaboratorRepository()))->run($this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    /**
     * Chức năng: Xử lý `POST /api/github/collaborators/add` — gửi lời mời thêm một người dùng GitHub làm cộng tác viên của repo.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `username` (tên tài khoản GitHub cần mời).
     *   - Đầu ra: `['collaborator' => [...]]` chứa thông tin lời mời/cộng tác viên vừa thêm.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->collaboratorRepository()`,
     *     `\App\GitHub\Collaborators\AddCollaborator::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `username` từ body và gọi `AddCollaborator::run()`.
     */
    public function githubAddCollaborator(): array
    {
        $this->request->requireMethod('POST');
        return ['collaborator' => (new \App\GitHub\Collaborators\AddCollaborator($this->collaboratorRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('username') ?? '')];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/collaborators/remove` — gỡ quyền cộng tác viên của một người dùng khỏi repo GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `username`.
     *   - Đầu ra: Mảng xác nhận gỡ thành công từ `RemoveCollaborator::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->collaboratorRepository()`,
     *     `\App\GitHub\Collaborators\RemoveCollaborator::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `username` từ body và giao cho `RemoveCollaborator::run()`.
     */
    public function githubRemoveCollaborator(): array
    {
        $this->request->requireMethod('POST');
        return (new \App\GitHub\Collaborators\RemoveCollaborator($this->collaboratorRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('username') ?? '');
    }

    /**
     * Chức năng: Xử lý `POST /api/github/collaborators/invitations/cancel` — thu hồi một lời mời cộng tác viên đang chờ xác nhận.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, và `id` (số nguyên dương — mã lời mời GitHub).
     *   - Đầu ra: Mảng kết quả hủy lời mời từ `CancelCollaboratorInvitation::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->request->json()`, `$this->collaboratorRepository()`,
     *     `\App\GitHub\Collaborators\CancelCollaboratorInvitation::run()`.
     *   - Ném `HttpException` (400) nếu `id` không phải số nguyên dương (`< 1`).
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST` và xác thực `id` trong JSON body là kiểu `int >= 1`.
     *   - Bước 2: Gọi `CancelCollaboratorInvitation::run()` với `owner`, `repo`, `$id`.
     */
    public function githubCancelCollaboratorInvitation(): array
    {
        $this->request->requireMethod('POST');
        $id = $this->request->json()['id'] ?? null;
        if (!is_int($id) || $id < 1) throw new HttpException('ID lời mời phải là số nguyên dương.');
        return (new \App\GitHub\Collaborators\CancelCollaboratorInvitation($this->collaboratorRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $id);
    }

    /**
     * Chức năng: Xử lý `GET /api/github/commits` — liệt kê lịch sử commit trên GitHub của một repo theo nhánh, tệp, tác giả, thời gian và trang.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `owner`, `repo`, `ref` (nhánh/tag/SHA), `path` (lọc theo đường dẫn), `page` (mặc định 1),
     *     và bộ lọc `author`, `since`, `until`.
     *   - Đầu ra: Mảng danh sách commit và thông tin phân trang từ `ListCommits::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\History\ListCommits::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Đọc toàn bộ tham số truy vấn và mảng bộ lọc `author`/`since`/`until` rồi truyền cho `ListCommits::run()`.
     */
    public function githubCommits(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\History\ListCommits($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', $this->request->query('ref') ?? '',
            $this->request->query('path') ?? '', $this->request->queryIntOrNull('page') ?? 1,
            ['author' => $this->request->query('author') ?? '', 'since' => $this->request->query('since') ?? '', 'until' => $this->request->query('until') ?? '']);
    }

    /**
     * Chức năng: Xử lý `GET /api/github/history-options` — lấy các tùy chọn bộ lọc cho màn hình lịch sử commit trên GitHub
     *   (ví dụ: danh sách nhánh, người đóng góp).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=<chủ repo>&repo=<tên repo>`.
     *   - Đầu ra: Mảng tùy chọn lọc lịch sử từ `GetHistoryOptions::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\History\GetHistoryOptions::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Đọc `owner`, `repo` và gọi `GetHistoryOptions::run()`.
     */
    public function githubHistoryOptions(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\History\GetHistoryOptions($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    /**
     * Chức năng: Xử lý `GET /api/github/commit` — xem chi tiết một commit cụ thể trên GitHub (thông tin tác giả, thống kê, diff các file thay đổi).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `owner`, `repo`, `sha` (mã commit), `page` (trang danh sách file trong commit, mặc định 1).
     *   - Đầu ra: Mảng chi tiết commit và diff từ `GetCommit::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\History\GetCommit::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Đọc `owner`, `repo`, `sha`, `page` rồi gọi `GetCommit::run()`.
     */
    public function githubCommit(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\History\GetCommit($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', $this->request->query('sha') ?? '', $this->request->queryIntOrNull('page') ?? 1);
    }

    /**
     * Chức năng: Xử lý `GET /api/github/commit-checks` — lấy trạng thái các bài kiểm tra tự động (GitHub Actions / CI check runs & commit statuses) của một commit.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=...&repo=...&sha=...`.
     *   - Đầu ra: Mảng tổng hợp kết quả kiểm tra CI (pass/fail/pending) từ `GetCommitChecks::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\History\GetCommitChecks::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Truyền `owner`, `repo`, `sha` vào `GetCommitChecks::run()` và trả kết quả.
     */
    public function githubCommitChecks(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\History\GetCommitChecks($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', $this->request->query('sha') ?? '');
    }

    /**
     * Chức năng: Hàm phụ trợ nội bộ tạo đối tượng `IssueRepository` dùng chung cho toàn bộ các endpoint quản lý Issues & Discussion.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (dùng `$this->githubRepositoryAccess` nếu đã tiêm, không thì khởi tạo mới).
     *   - Đầu ra: Đối tượng `\App\GitHub\Issues\IssueRepository`.
     *
     * Gọi đến đâu:
     *   - Khởi tạo `\App\GitHub\Issues\IssueRepository` và (nếu cần) `\App\GitHub\Repository\RepositoryAccess`.
     *
     * Cách hoạt động:
     *   - Bước 1: Tạo và trả về `IssueRepository` gắn kèm lớp truy cập `RepositoryAccess`.
     */
    private function issueRepository(): \App\GitHub\Issues\IssueRepository
    {
        return new \App\GitHub\Issues\IssueRepository($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    /**
     * Chức năng: Xử lý `GET /api/github/issues` — liệt kê và lọc danh sách Issues của một kho GitHub
     *   theo trạng thái (open/closed), từ khóa tìm kiếm, nhãn, tác giả, người được giao, loại issue và thứ tự sắp xếp.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `owner`, `repo`, `state` (mặc định `'open'`), `q`, `label`, `page` (mặc định 1),
     *     `author`, `assignee`, `type`, `sort` (mặc định `'created-desc'`).
     *   - Đầu ra: Mảng danh sách issues và thông tin phân trang từ `ListIssues::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->issueRepository()`, `\App\GitHub\Issues\ListIssues::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Đọc toàn bộ tham số lọc và sắp xếp từ query rồi truyền cho `ListIssues::run()`.
     */
    public function githubIssues(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Issues\ListIssues($this->issueRepository()))->run($this->request->query('owner') ?? '',
            $this->request->query('repo') ?? '', $this->request->query('state') ?? 'open', $this->request->query('q') ?? '',
            $this->request->query('label') ?? '', $this->request->queryIntOrNull('page') ?? 1,
            ['author' => $this->request->query('author') ?? '', 'assignee' => $this->request->query('assignee') ?? '',
                'type' => $this->request->query('type') ?? '', 'sort' => $this->request->query('sort') ?? 'created-desc']);
    }

    /**
     * Chức năng: Xử lý `GET /api/github/issue` — đọc thông tin chi tiết của một Issue cụ thể theo số thứ tự (`#number`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=...&repo=...&number=<số issue>`.
     *   - Đầu ra: `['issue' => [...]]` chứa tiêu đề, nội dung, trạng thái, nhãn, người phụ trách...
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->issueRepository()`, `\App\GitHub\Issues\GetIssue::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Đọc `owner`, `repo`, `number` (mặc định 0 để service báo lỗi hợp lệ nếu thiếu) và gọi `GetIssue::run()`.
     */
    public function githubIssue(): array
    {
        $this->request->requireMethod('GET');
        return ['issue' => (new \App\GitHub\Issues\GetIssue($this->issueRepository()))->run($this->request->query('owner') ?? '',
            $this->request->query('repo') ?? '', $this->request->queryIntOrNull('number') ?? 0)];
    }

    /**
     * Chức năng: Xử lý `GET /api/github/issues/options` — lấy dữ liệu phụ trợ cho biểu mẫu tạo/lọc Issue
     *   (danh sách nhãn, thành viên có thể gán assignee, milestone, loại issue...).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=...&repo=...`.
     *   - Đầu ra: Mảng các tùy chọn metadata của repo từ `GetIssueOptions::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->issueRepository()`, `\App\GitHub\Issues\GetIssueOptions::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Gọi `GetIssueOptions::run()` với `owner` và `repo`.
     */
    public function githubIssueOptions(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Issues\GetIssueOptions($this->issueRepository()))->run($this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    /**
     * Chức năng: Xử lý `POST /api/github/issues/create` — tạo một Issue mới trên kho lưu trữ GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, cùng các trường của issue (`title`, `body`, `labels`, `assignees`, ...).
     *   - Đầu ra: `['issue' => [...]]` — thông tin chi tiết Issue vừa được GitHub tạo.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->issueRepository()`, `\App\GitHub\Issues\CreateIssue::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Truyền `owner`, `repo` và toàn bộ mảng JSON body cho `CreateIssue::run()` tự xác thực và gửi lên GitHub.
     */
    public function githubCreateIssue(): array
    {
        $this->request->requireMethod('POST');
        return ['issue' => (new \App\GitHub\Issues\CreateIssue($this->issueRepository()))->run($this->request->bodyString('owner') ?? '',
            $this->request->bodyString('repo') ?? '', $this->request->json())];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/issues/update` — cập nhật thông tin một Issue đã có
     *   (sửa tiêu đề/mô tả, đóng/mở lại trạng thái, thay đổi nhãn hoặc người được giao).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `number` (số nguyên dương), và các trường cần cập nhật.
     *   - Đầu ra: `['issue' => [...]]` — dữ liệu Issue sau khi cập nhật.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->issueRepository()`, `\App\GitHub\Issues\UpdateIssue::run()`.
     *   - Ném `HttpException` (400) nếu `number` không phải số nguyên dương (`< 1`).
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST` và xác thực `number` là số nguyên `>= 1`.
     *   - Bước 2: Gọi `UpdateIssue::run()` với `owner`, `repo`, `$number` và toàn bộ payload JSON.
     */
    public function githubUpdateIssue(): array
    {
        $this->request->requireMethod('POST');
        $number = $this->request->json()['number'] ?? null;
        if (!is_int($number) || $number < 1) throw new HttpException('Số issue phải là số nguyên dương.');
        return ['issue' => (new \App\GitHub\Issues\UpdateIssue($this->issueRepository()))->run($this->request->bodyString('owner') ?? '',
            $this->request->bodyString('repo') ?? '', $number, $this->request->json())];
    }

    /**
     * Chức năng: Xử lý `GET /api/github/issues/activity` — lấy dòng thời gian thảo luận (bình luận và các sự kiện đóng/mở/gắn nhãn) của một Issue.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=...&repo=...&number=<số issue>&page=<số trang, mặc định 1>`.
     *   - Đầu ra: Mảng danh sách bình luận/sự kiện theo trang từ `GetIssueActivity::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `$this->issueRepository()`,
     *     `\App\GitHub\Issues\Discussion\GetIssueActivity::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET`.
     *   - Bước 2: Truyền `owner`, `repo`, `number`, `page` vào `GetIssueActivity::run()`.
     */
    public function githubIssueActivity(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Issues\Discussion\GetIssueActivity($this->issueRepository()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '',
            $this->request->queryIntOrNull('number') ?? 0, $this->request->queryIntOrNull('page') ?? 1);
    }

    /**
     * Chức năng: Xử lý `POST /api/github/issues/comment` — gửi một bình luận mới vào cuộc thảo luận của một Issue.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `number` (số nguyên dương), `body` (nội dung bình luận Markdown).
     *   - Đầu ra: `['comment' => [...]]` — thông tin bình luận vừa đăng thành công.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->issueRepository()`,
     *     `\App\GitHub\Issues\Discussion\CreateIssueComment::run()`.
     *   - Ném `HttpException` (400) nếu `number` không phải số nguyên dương.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST` và xác thực `number` là `int >= 1`.
     *   - Bước 2: Đọc `owner`, `repo`, `body` rồi gọi `CreateIssueComment::run()`.
     */
    public function githubCreateIssueComment(): array
    {
        $this->request->requireMethod('POST');
        $number = $this->request->json()['number'] ?? null;
        if (!is_int($number) || $number < 1) throw new HttpException('Số issue phải là số nguyên dương.');
        return ['comment' => (new \App\GitHub\Issues\Discussion\CreateIssueComment($this->issueRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '',
            $number, $this->request->bodyString('body') ?? '')];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/issues/preview` — chuyển đổi văn bản Markdown sang HTML xem trước
     *   đúng theo phong cách GitHub Flavored Markdown (hỗ trợ tham chiếu `#123`, `@user` trong ngữ cảnh repo).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `text` (nội dung Markdown cần xem trước).
     *   - Đầu ra: `['html' => '<chuỗi HTML đã render>']`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->issueRepository()`, `\App\GitHub\Issues\PreviewMarkdown::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `text` từ body và giao cho `PreviewMarkdown::run()` nhờ GitHub dựng HTML.
     */
    public function githubIssuePreview(): array
    {
        $this->request->requireMethod('POST');
        return ['html' => (new \App\GitHub\Issues\PreviewMarkdown($this->issueRepository()))->run($this->request->bodyString('owner') ?? '',
            $this->request->bodyString('repo') ?? '', $this->request->bodyString('text') ?? '')];
    }

    /**
     * Chức năng: Xử lý `GET /api/github/labels` — liệt kê toàn bộ các nhãn (Labels) hiện có của một repo GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=...&repo=...`.
     *   - Đầu ra: Mảng danh sách nhãn (tên, mã màu, mô tả) từ `ListLabels::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\Labels\ListLabels::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET` và gọi `ListLabels::run()` theo `owner`, `repo`.
     */
    public function githubLabels(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Labels\ListLabels($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    /**
     * Chức năng: Xử lý `POST /api/github/labels/create` — tạo một nhãn (Label) mới cho repo GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `name` (tên nhãn), `color` (mã màu hex), `description` (mô tả).
     *   - Đầu ra: `['label' => [...]]` — thông tin nhãn vừa tạo.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Labels\CreateLabel::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `name`, `color`, `description` và gọi `CreateLabel::run()`.
     */
    public function githubCreateLabel(): array
    {
        $this->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\CreateLabel($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('name') ?? '',
            $this->request->bodyString('color') ?? '', $this->request->bodyString('description') ?? '')];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/labels/update` — chỉnh sửa tên, màu sắc, mô tả hoặc trạng thái lưu trữ của một nhãn đã có.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `original` (tên cũ của nhãn), `name` (tên mới), `color`, `description`, `archived` (bool).
     *   - Đầu ra: `['label' => [...]]` — thông tin nhãn sau khi cập nhật.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Labels\UpdateLabel::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST`.
     *   - Bước 2: Đọc toàn bộ thông số nhãn cũ/mới từ body và giao cho `UpdateLabel::run()`.
     */
    public function githubUpdateLabel(): array
    {
        $this->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\UpdateLabel($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('original') ?? '',
            $this->request->bodyString('name') ?? '', $this->request->bodyString('color') ?? '', $this->request->bodyString('description') ?? '', $this->request->bodyBool('archived'))];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/labels/delete` — xóa vĩnh viễn một nhãn khỏi repo GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `name` (tên nhãn cần xóa).
     *   - Đầu ra: `['label' => [...]]` — kết quả xác nhận xóa từ `DeleteLabel::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Labels\DeleteLabel::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `name` và gọi `DeleteLabel::run()`.
     */
    public function githubDeleteLabel(): array
    {
        $this->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\DeleteLabel($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('name') ?? '')];
    }

    /**
     * Chức năng: Xử lý `GET /api/github/branches` — liệt kê toàn bộ các nhánh (branches) của một kho lưu trữ trên GitHub,
     *   kèm thông tin nhánh mặc định và trạng thái bảo vệ nhánh.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query `?owner=...&repo=...`.
     *   - Đầu ra: Mảng danh sách nhánh từ `ListBranches::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\Branches\ListBranches::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Dùng `$this->githubBranchRepository` (hoặc tạo mới `BranchRepository`) để gọi `ListBranches::run()`.
     */
    public function githubBranches(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Branches\ListBranches($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    /**
     * Chức năng: Xử lý `POST /api/github/branches/create` — tạo một nhánh mới trên GitHub từ một nhánh/commit nguồn.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `name` (tên nhánh mới), `source` (nhánh hoặc SHA nguồn).
     *   - Đầu ra: `['branch' => [...]]` — thông tin nhánh vừa tạo.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Branches\CreateBranch::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `name`, `source` từ body và giao cho `CreateBranch::run()`.
     */
    public function githubCreateBranch(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\CreateBranch($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '',
            $this->request->bodyString('name') ?? '', $this->request->bodyString('source') ?? '')];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/branches/merge` — gộp (merge) thay đổi từ nhánh nguồn vào nhánh đích ngay trên GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `source` (nhánh nguồn chứa thay đổi), `target` (nhánh đích nhận thay đổi).
     *   - Đầu ra: `['branch' => [...]]` — kết quả merge commit từ `MergeBranches::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Branches\MergeBranches::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `source`, `target` và gọi `MergeBranches::run()`.
     */
    public function githubMergeBranches(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\MergeBranches($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '',
            $this->request->bodyString('source') ?? '', $this->request->bodyString('target') ?? '')];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/branches/rename` — đổi tên một nhánh đang có trên GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `name` (tên nhánh hiện tại), `newName` (tên nhánh mới).
     *   - Đầu ra: `['branch' => [...]]` — thông tin nhánh sau khi đổi tên.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Branches\RenameBranch::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `name`, `newName` và gọi `RenameBranch::run()`.
     */
    public function githubRenameBranch(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\RenameBranch($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '',
            $this->request->bodyString('name') ?? '', $this->request->bodyString('newName') ?? '')];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/branches/delete` — xóa một nhánh khỏi kho lưu trữ trên GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `name` (tên nhánh cần xóa).
     *   - Đầu ra: `['branch' => [...]]` — xác nhận xóa từ `DeleteBranch::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Branches\DeleteBranch::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `name` và gọi `DeleteBranch::run()`.
     */
    public function githubDeleteBranch(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\DeleteBranch($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('name') ?? '')];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/branches/default` — đặt một nhánh làm nhánh mặc định (default branch) của repo GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `name` (tên nhánh muốn đặt làm mặc định).
     *   - Đầu ra: `['branch' => [...]]` — thông tin xác nhận cập nhật nhánh mặc định.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\Branches\SetDefaultBranch::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST`.
     *   - Bước 2: Đọc `owner`, `repo`, `name` và gọi `SetDefaultBranch::run()`.
     */
    public function githubSetDefaultBranch(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\SetDefaultBranch($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('name') ?? '')];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/push-preview` — đồng bộ thông tin từ remote GitHub (có xác thực)
     *   và tính trước danh sách các commit/thay đổi sẽ được đẩy lên khi bấm Push.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `cwd`, `owner`, `repo`, `branch` (nhánh đích tùy chọn).
     *   - Đầu ra: `['preview' => [...]]` chứa chi tiết nhánh cục bộ, nhánh từ xa, danh sách commit/file sắp đẩy.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->repository()`,
     *     `\App\GitHub\ResolveGitHubPushTarget::run()`, `\App\Git\Push\ReadPushPreview::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST` và mở repo cục bộ qua `$this->repository()`.
     *   - Bước 2: Phân giải URL remote và biến môi trường xác thực (`$target['env']`) qua `ResolveGitHubPushTarget` (cờ `true` = cần xác thực).
     *   - Bước 3: Chạy `ReadPushPreview` (với cờ fetch từ xa bật `true`) để lấy dữ liệu xem trước mới nhất.
     */
    public function githubPushPreview(): array
    {
        $this->request->requireMethod('POST');
        $repository = $this->repository();
        $target = (new \App\GitHub\ResolveGitHubPushTarget())->run($repository, $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', true);
        return ['preview' => (new \App\Git\Push\ReadPushPreview($repository))->run($target['url'], $target['remote'], $this->request->bodyString('branch'), true, $target['env'], true)];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/push` — thực hiện đẩy mã nguồn từ kho Git cục bộ lên kho GitHub
     *   (hỗ trợ 2 chế độ: đẩy toàn bộ các commit cục bộ, HOẶC chỉ chọn đẩy một danh sách tệp cụ thể).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `cwd`, `owner`, `repo`, `branch` (nhánh đích), `head` (nhánh/mốc cục bộ),
     *     `target` (ref đích), `message` (ghi chú commit nếu cần), và tùy chọn `files` (danh sách tệp cần đẩy riêng).
     *   - Đầu ra: `['push' => [...]]` — kết quả đẩy code từ `PushSelectedFiles` hoặc `PushCommits`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `$this->repository()`, `\App\GitHub\ResolveGitHubPushTarget::run()`,
     *     và `\App\Git\Push\PushSelectedFiles::run()` hoặc `\App\Git\Push\PushCommits::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST`, mở repo cục bộ và phân giải đích push kèm thông tin xác thực qua `ResolveGitHubPushTarget`.
     *   - Bước 2: Kiểm tra JSON body có khóa `'files'` hay không:
     *     + Nếu CÓ khóa `'files'` -> chạy `PushSelectedFiles` để chỉ đóng gói và đẩy đúng các tệp được chọn.
     *     + Nếu KHÔNG có khóa `'files'` -> chạy `PushCommits` để đẩy các commit theo luồng Git chuẩn.
     */
    public function githubPush(): array
    {
        $this->request->requireMethod('POST');
        $repository = $this->repository();
        $target = (new \App\GitHub\ResolveGitHubPushTarget())->run($repository, $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', true);
        // Nếu người dùng gửi danh sách 'files' thì chuyển sang chế độ chỉ đẩy các tệp được chọn.
        if (array_key_exists('files', $this->request->json())) {
            return ['push' => (new \App\Git\Push\PushSelectedFiles($repository))->run($target['url'], $target['remote'],
                $this->request->bodyString('branch') ?? '', $this->request->bodyString('head') ?? '', $this->request->bodyString('target') ?? '',
                $this->request->bodyStringList('files'), $this->request->bodyString('message') ?? '', $target['env'])];
        }
        return ['push' => (new \App\Git\Push\PushCommits($repository))->run($target['url'], $target['remote'],
            $this->request->bodyString('branch') ?? '', $this->request->bodyString('head') ?? '', $this->request->bodyString('target') ?? '', $target['env'], $this->request->bodyString('message'))];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/create` — tạo một kho lưu trữ (repository) hoàn toàn mới trên tài khoản GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `name` (tên repo), `description` (mô tả), `private` (riêng tư hay công khai),
     *     `readme` (khởi tạo kèm README), `gitignore` (mẫu .gitignore), `license` (giấy phép), `hash` (mặc định `'sha1'`).
     *   - Đầu ra: `['repository' => [...]]` — thông tin repo vừa tạo (URL, clone URL, nhánh mặc định...).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `\App\GitHub\CreateGitHubRepository::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc `POST`.
     *   - Bước 2: Đọc toàn bộ 7 trường cấu hình repo từ body và giao cho `CreateGitHubRepository::run()`.
     */
    public function githubCreate(): array
    {
        $this->request->requireMethod('POST');
        return ['repository' => ($this->githubRepoCreator ?? new \App\GitHub\CreateGitHubRepository())->run(
            $this->request->bodyString('name') ?? '',
            $this->request->bodyString('description') ?? '',
            $this->request->bodyBool('private'),
            $this->request->bodyBool('readme'),
            $this->request->bodyString('gitignore') ?? '',
            $this->request->bodyString('license') ?? '',
            $this->request->bodyString('hash') ?? 'sha1',
        )];
    }

    /**
     * Chức năng: Xử lý `GET /api/github/repo-options` — lấy danh sách mẫu `.gitignore` và giấy phép (`license`)
     *   có sẵn để hiển thị trong biểu mẫu "Tạo repository GitHub mới".
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Mảng chứa các tùy chọn template từ `GetGitHubRepositoryOptions::run()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `\App\GitHub\GetGitHubRepositoryOptions::run()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận `GET` và gọi `GetGitHubRepositoryOptions::run()`.
     */
    public function githubRepoOptions(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\GetGitHubRepositoryOptions())->run();
    }

    /**
     * Chức năng: Xử lý `GET /api/github/repo?owner=...&repo=...&ref=...&path=...` — xem tổng quan một kho GitHub
     *   (thông tin repo, danh sách nhánh, cây tệp tại thư mục `path`, và nội dung README nếu có).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `owner`, `repo`, `ref` (nhánh/tag/SHA tùy chọn), `path` (thư mục con cần xem, mặc định gốc `''`).
     *   - Đầu ra: Mảng dữ liệu tổng quan repository từ `ReadGitHubRepository::readOverview()`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `ReadGitHubRepository::readOverview()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Dùng `$this->githubRepoReader` (hoặc tạo mới `ReadGitHubRepository`) và gọi `readOverview()`.
     *
     * @return array<string, mixed>
     */
    public function githubRepo(): array
    {
        $this->request->requireMethod('GET');
        $reader = $this->githubRepoReader ?? new ReadGitHubRepository();

        return $reader->readOverview(
            $this->request->query('owner') ?? '',
            $this->request->query('repo') ?? '',
            $this->request->query('ref'),
            $this->request->query('path') ?? '',
        );
    }

    /**
     * Chức năng: Xử lý `GET /api/github/file?owner=...&repo=...&path=...&ref=...` — đọc nội dung chi tiết một tệp trên GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `owner`, `repo`, `path` (đường dẫn tệp trong repo), `ref` (nhánh/commit tùy chọn).
     *   - Đầu ra: `['file' => [...]]` chứa nội dung giải mã, kích thước, loại tệp (văn bản/nhị phân/ảnh...).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `ReadGitHubRepository::readFile()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET`.
     *   - Bước 2: Gọi `ReadGitHubRepository::readFile()` và bọc kết quả dưới khóa `file`.
     *
     * @return array<string, mixed>
     */
    public function githubFile(): array
    {
        $this->request->requireMethod('GET');
        $reader = $this->githubRepoReader ?? new ReadGitHubRepository();

        return ['file' => $reader->readFile(
            $this->request->query('owner') ?? '',
            $this->request->query('repo') ?? '',
            $this->request->query('path') ?? '',
            $this->request->query('ref'),
        )];
    }

    /**
     * Chức năng: Xử lý `POST /api/github/clone` — tự động chạy `git clone` nhánh đang xem trên GitHub
     *   về thư mục Downloads (hoặc về `targetDir` nếu người dùng tự chỉ định).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: JSON body gồm `owner`, `repo`, `ref` (nhánh tùy chọn), `targetDir` (thư mục cha chứa repo clone, tùy chọn).
     *   - Đầu ra: `['clone' => [...]]` chứa đường dẫn thư mục vừa clone xong.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('POST')`, `set_time_limit(0)`, `$this->guard->resolve()`,
     *     `$this->resolveDownloadsDirectory()`, `ReadGitHubRepository::cloneBranch()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `POST` và tắt giới hạn thời gian PHP (`set_time_limit(0)`) vì clone repo lớn có thể mất vài phút.
     *   - Bước 2: Xác định thư mục đích: nếu người dùng truyền `targetDir` thì kiểm duyệt qua `PathGuard`,
     *     nếu không thì tự tìm thư mục Downloads an toàn qua `$this->resolveDownloadsDirectory()`.
     *   - Bước 3: Giao cho `ReadGitHubRepository::cloneBranch()` chạy lệnh `git clone` và trả kết quả.
     *
     * @return array<string, mixed>
     */
    public function githubClone(): array
    {
        $this->request->requireMethod('POST');
        // Tắt giới hạn thời gian chạy PHP vì quá trình tải và clone repo lớn có thể kéo dài.
        set_time_limit(0);
        $requestedDir = $this->request->bodyString('targetDir');
        $targetParent = $requestedDir !== null && trim($requestedDir) !== ''
            ? $this->guard->resolve($requestedDir)
            : $this->resolveDownloadsDirectory();
        $reader = $this->githubRepoReader ?? new ReadGitHubRepository();

        return ['clone' => $reader->cloneBranch(
            $this->runner,
            $this->request->bodyString('owner') ?? '',
            $this->request->bodyString('repo') ?? '',
            $this->request->bodyString('ref'),
            $targetParent,
        )];
    }

    /**
     * Chức năng: Hàm phụ trợ nội bộ tìm (hoặc tự tạo mới nếu thư mục cha được phép) thư mục `Downloads`
     *   nằm trong vùng an toàn của `PathGuard` để làm nơi lưu mặc định khi clone repo từ GitHub.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (tự dò từ biến môi trường `XDG_DOWNLOAD_DIR`, `HOME`/`USERPROFILE`, và `$this->defaultCwd`).
     *   - Đầu ra: `string` — đường dẫn thật của thư mục lưu repo clone đã được `PathGuard` phê duyệt.
     *
     * Gọi đến đâu:
     *   - Gọi `getenv()`, `is_dir()`, `dirname()`, `basename()`, `mkdir()`, `$this->guard->resolve()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Lập danh sách ứng viên theo thứ tự ưu tiên: `XDG_DOWNLOAD_DIR` -> `<HOME>/Downloads` -> `<defaultCwd>/Downloads`.
     *   - Bước 2: Duyệt từng ứng viên:
     *     + Nếu đã tồn tại và vượt qua `$this->guard->resolve()` -> dùng ngay.
     *     + Nếu chưa tồn tại nhưng thư mục cha tồn tại và nằm trong vùng `PathGuard` -> tự tạo thư mục con bằng `@mkdir(..., 0755, true)` rồi trả về.
     *     + Nếu ứng viên nào bị `DirectoryException` (nằm ngoài vùng cho phép) -> bỏ qua và thử ứng viên kế tiếp.
     *   - Bước 3: Nếu tất cả ứng viên đều không dùng được -> lùi về `$this->guard->resolve($this->defaultCwd)`.
     */
    private function resolveDownloadsDirectory(): string
    {
        $candidates = [];
        $xdgDownload = getenv('XDG_DOWNLOAD_DIR');
        if (is_string($xdgDownload) && trim($xdgDownload) !== '') {
            $candidates[] = trim($xdgDownload);
        }
        $home = getenv('HOME') ?: getenv('USERPROFILE') ?: '';
        if (is_string($home) && trim($home) !== '') {
            $candidates[] = rtrim($home, '/\\') . DIRECTORY_SEPARATOR . 'Downloads';
        }
        $candidates[] = rtrim($this->defaultCwd, '/\\') . DIRECTORY_SEPARATOR . 'Downloads';

        foreach ($candidates as $dir) {
            // Ưu tiên dùng ngay nếu thư mục Downloads đã có sẵn và nằm trong vùng PathGuard cho phép.
            if (is_dir($dir)) {
                try {
                    return $this->guard->resolve($dir);
                } catch (DirectoryException) {
                    continue;
                }
            }
            // Nếu thư mục Downloads chưa tồn tại nhưng thư mục cha hợp lệ -> tự tạo mới bên trong vùng cho phép.
            $parent = dirname($dir);
            if ($parent !== '' && is_dir($parent)) {
                try {
                    $resolvedParent = $this->guard->resolve($parent);
                    $target = $resolvedParent . DIRECTORY_SEPARATOR . basename($dir);
                    if (!is_dir($target)) {
                        @mkdir($target, 0755, true);
                    }
                    if (is_dir($target)) {
                        return $this->guard->resolve($target);
                    }
                } catch (DirectoryException) {
                    continue;
                }
            }
        }

        // Phương án dự phòng cuối cùng nếu không có thư mục Downloads nào khả dụng.
        return $this->guard->resolve($this->defaultCwd);
    }

    /**
     * Chức năng: Xử lý `GET /api/github/zip?owner=...&repo=...&ref=...` — tải mã nguồn dạng tệp nén `.zip`
     *   của nhánh đang xem trên GitHub (`<repo>-<nhánh>.zip`) trực tiếp về trình duyệt.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Query gồm `owner`, `repo`, `ref` (nhánh/tag/SHA tùy chọn).
     *   - Đầu ra: `['__binary' => ['body' => ..., 'filename' => ..., 'contentType' => ...]]`
     *     (khóa đặc biệt `__binary` báo hiệu cho `router.php` xuất tệp tải xuống thay vì JSON).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->requireMethod('GET')`, `set_time_limit(0)`, `ReadGitHubRepository::downloadZip()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `GET` và tắt giới hạn thời gian chạy PHP (`set_time_limit(0)`) cho tệp ZIP lớn.
     *   - Bước 2: Gọi `ReadGitHubRepository::downloadZip()` tải luồng ZIP từ GitHub và bọc trong khóa `__binary`.
     *
     * @return array<string, mixed>
     */
    public function githubZip(): array
    {
        $this->request->requireMethod('GET');
        set_time_limit(0);
        $reader = $this->githubRepoReader ?? new ReadGitHubRepository();

        return ['__binary' => $reader->downloadZip(
            $this->request->query('owner') ?? '',
            $this->request->query('repo') ?? '',
            $this->request->query('ref'),
        )];
    }

    /**
     * Chức năng: Hàm phụ trợ nội bộ lấy dịch vụ xác thực GitHub (`AuthenticateGitHub`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: Đối tượng `AuthenticateGitHub` (tái sử dụng bản đã truyền từ `router.php` hoặc tự tạo mới nếu rỗng).
     *
     * Gọi đến đâu:
     *   - Khởi tạo `new AuthenticateGitHub()` trong trường hợp `$this->github` là `null`.
     *
     * Cách hoạt động:
     *   - Bước 1: Trả về `$this->github ?? new AuthenticateGitHub()`.
     */
    private function githubAuth(): AuthenticateGitHub
    {
        return $this->github ?? new AuthenticateGitHub();
    }

    /**
     * Chức năng: Hàm phụ trợ nội bộ lấy đường dẫn thư mục làm việc hiện tại (`cwd`) mà người dùng đang chọn
     *   và xác thực nó nằm trong vùng được phép của `PathGuard`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (đọc `$this->request->cwd()`, nếu không có thì dùng `$this->defaultCwd`).
     *   - Đầu ra: `string` — đường dẫn thật của thư mục đã vượt qua kiểm duyệt bảo mật.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->request->cwd()` và `$this->guard->resolve()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy `cwd` từ yêu cầu (rỗng thì lùi về `$this->defaultCwd`).
     *   - Bước 2: Truyền cho `$this->guard->resolve()` kiểm tra tồn tại & quyền truy cập, rồi trả về đường dẫn thật.
     */
    private function directory(): string
    {
        return $this->guard->resolve($this->request->cwd() ?? $this->defaultCwd);
    }

    /**
     * Chức năng: Hàm phụ trợ nội bộ mở đối tượng kho lưu trữ Git (`GitRepository`) tại thư mục người dùng đang chọn.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có (dùng `$this->runner` và `$this->directory()`).
     *   - Đầu ra: Đối tượng `GitRepository` sẵn sàng chạy các lệnh Git (sẽ tự báo lỗi nếu thư mục chưa phải là kho Git).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->directory()` và khởi tạo `new GitRepository($this->runner, ...)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy đường dẫn thư mục an toàn qua `$this->directory()`.
     *   - Bước 2: Khởi tạo và trả về `new GitRepository($this->runner, $dir)`.
     */
    private function repository(): GitRepository
    {
        return new GitRepository($this->runner, $this->directory());
    }
}
