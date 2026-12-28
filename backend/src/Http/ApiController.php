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
 * "QUẦY PHỤC VỤ": mỗi hàm public ở đây xử lý một địa chỉ API mà trang web gọi tới.
 *
 * Mỗi hàm đều làm theo cùng một khuôn:
 *   1. Kiểm tra cách gọi đúng chưa (GET hay POST).
 *   2. Lấy tham số trang web gửi lên (thư mục, tên file, lời ghi chú, ...).
 *   3. Nhờ đúng "chuyên viên" làm việc thật (các class trong Git hoặc Machine).
 *   4. Trả kết quả về; router.php sẽ gửi đi dưới dạng JSON.
 *
 * File này KHÔNG tự làm việc với git hay thư mục — chỉ điều phối.
 */
final class ApiController
{
    /** Bảng tra: địa chỉ API => tên hàm xử lý bên dưới. router.php dùng bảng này. */
    public const ROUTES = [
        '/api/check' => 'check',
        '/api/explorer' => 'explorer',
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
     * Nhận đủ "đồ nghề" từ router.php:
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
     * GET /api/check — "Kiểm tra tổng quát", trang web gọi khi mở và khi bấm "Kiểm tra".
     * Trả về: git ở đâu, phiên bản mấy, các thư mục được phép, thư mục đang chọn, và nó có phải repo không.
     * Nếu thư mục đang chọn không hợp lệ: vẫn gửi kèm thông tin git (vì git vẫn ổn), chỉ báo lỗi thư mục.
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
            // Git vẫn dùng được, chỉ thư mục được chọn là không hợp lệ.
            throw new HttpException($ex->getMessage(), 400, $info);
        }

        return ['cwd' => $cwd, 'isRepository' => $this->runner->isRepository($cwd)] + $info;
    }

    /**
     * GET /api/browse?path=... — phục vụ hộp thoại "Chọn thư mục…".
     * Không có path: danh sách thư mục gốc được phép; có path: các thư mục con của nó.
     *
     * @return array<string, mixed>
     */
    public function browse(): array
    {
        $this->request->requireMethod('GET');

        return ['browse' => (new DirectoryBrowser($this->guard))->list($this->request->query('path'))];
    }

    /**
     * POST /api/pick-folder — mở hộp thoại chọn thư mục thật của hệ điều hành.
     * Body tuỳ chọn: {"start": "<thư mục mở sẵn>"}.
     *
     * @return array<string, mixed>
     */
    public function pickFolder(): array
    {
        $this->request->requireMethod('POST');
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
     * POST /api/init — nút "Khởi tạo repo (git init)".
     * Tạo repo trong thư mục đang chọn (tên nhánh đầu tiên mặc định "main").
     * Nếu có bật "addAll": add luôn mọi file. Bước add lỗi thì repo vẫn được tạo, chỉ báo lỗi phần add.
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
     * /api/identity — tên và email dùng khi commit.
     * GET: xem tên/email (có cwd: giá trị thực tế khi commit trong thư mục đó; không có: chỉ cấu hình toàn máy).
     * POST: lưu cho toàn máy, giống `git config --global user.name/user.email`.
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
     * GET /api/status — tình trạng repo: nhánh hiện tại, file đã add / chưa add / mới / xung đột.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $this->request->requireMethod('GET');

        return ['status' => (new ReadWorkingTreeStatus($this->repository()))->run()->toArray()];
    }

    /**
     * POST /api/add — đưa thay đổi vào khu chờ commit.
     * Tham số: "paths" (danh sách file), hoặc "all": true (add tất cả), hoặc "update": true (chỉ file đã theo dõi).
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
     * POST /api/commit — lưu các thay đổi đã add thành một commit.
     * Tham số: "message" (lời ghi chú, bắt buộc), và các tùy chọn bật/tắt "amend", "allowEmpty", "all".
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
     * GET /api/log — lịch sử commit, theo từng trang.
     * Tham số: "limit" (số commit mỗi trang, mặc định 20), "skip" (bỏ qua bao nhiêu commit đầu),
     * "revision" (từ nhánh/commit nào), "path" (chỉ commit đụng tới file này).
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
     * GET /api/diff — xem thay đổi.
     * Tham số: "mode" = worktree (chưa add, mặc định) / staged (đã add) / commit (một commit "to") / commits (giữa 2 commit "from" và "to"),
     * "path" (chỉ xem một file).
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
     * GET /api/blame — xem từng dòng của file do ai viết.
     * Tham số: "file" (bắt buộc), "lineStart"/"lineEnd" (khoảng dòng), "revision" (ở thời điểm nào).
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

    public function explorer(): array
    {
        $this->request->requireMethod('GET');

        if ($this->request->query('tracked') === '1') {
            return ['files' => (new RestoreRepositoryFiles($this->repository()))->listTrackedFiles()];
        }

        return (new BrowseRepositoryFiles($this->repository()))->run($this->request->query('file'));
    }

    public function restore(): array
    {
        $this->request->requireMethod('POST');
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
     * GET /api/analysis/demo — đồ thị dự án mẫu cho Codebase Constellation.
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
     * GET /api/analysis/scan?dir=... — quét và phân tích một thư mục trong vùng được phép.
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
     * POST /api/analysis/analyze — phân tích danh sách tệp gửi từ giao diện.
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
     * POST /api/analysis/export — xuất gói sơ đồ chạy offline (HTML đơn và bộ HTML+CSS+JS).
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
     * GET /api/github/status — kiểm tra trạng thái đăng nhập GitHub hiện tại.
     *
     * @return array<string, mixed>
     */
    public function githubStatus(): array
    {
        $this->request->requireMethod('GET');

        return ['github' => $this->githubAuth()->status()];
    }

    /**
     * POST /api/github/login — đăng nhập GitHub bằng Personal Access Token.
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
     * POST /api/github/logout — đăng xuất GitHub và xóa phiên lưu cục bộ.
     *
     * @return array<string, mixed>
     */
    public function githubLogout(): array
    {
        $this->request->requireMethod('POST');

        return ['github' => $this->githubAuth()->logout()];
    }

    /**
     * POST /api/github/device/start — bắt đầu đăng nhập trình duyệt (GitHub OAuth Device Flow).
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
     * POST /api/github/device/poll — kiểm tra người dùng đã xác nhận trên trình duyệt chưa.
     *
     * @return array<string, mixed>
     */
    public function githubDevicePoll(): array
    {
        $this->request->requireMethod('POST');

        return $this->githubAuth()->pollDeviceLogin(new ConfigureGitIdentity($this->runner));
    }

    /**
     * POST /api/github/device/cancel — hủy phiên chờ xác nhận trình duyệt.
     *
     * @return array<string, mixed>
     */
    public function githubDeviceCancel(): array
    {
        $this->request->requireMethod('POST');

        return $this->githubAuth()->cancelDeviceLogin();
    }

    /**
     * GET /api/github/repos — liệt kê các repository thuộc tài khoản GitHub đang đăng nhập.
     *
     * @return array<string, mixed>
     */
    public function githubRepos(): array
    {
        $this->request->requireMethod('GET');
        $service = $this->githubRepos ?? new ListGitHubRepositories();

        return ['repos' => $service->run()];
    }

    public function githubDiscover(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Discovery\SearchGitHub($this->githubDiscovery ?? new \App\GitHub\Discovery\DiscoveryRepository()))->run($this->request->query('q') ?? '');
    }

    public function githubForkOptions(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Forks\GetForkOptions($this->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run($this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    public function githubCreateFork(): array
    {
        $this->request->requireMethod('POST');
        return (new \App\GitHub\Forks\CreateFork($this->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('destination') ?? '',
            $this->request->bodyString('name') ?? '', $this->request->bodyString('description') ?? '', $this->request->bodyBool('defaultBranchOnly'));
    }

    public function githubForkStatus(): array
    {
        $this->request->requireMethod('GET');
        $id = $this->request->query('id') ?? '';
        if (!ctype_digit($id) || strlen($id) > 15) throw new HttpException('ID fork không hợp lệ.', 400);
        return (new \App\GitHub\Forks\GetForkStatus($this->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', $this->request->query('destination') ?? '', $this->request->query('name') ?? '', (int) $id);
    }

    public function githubProfile(): array
    {
        $this->request->requireMethod('GET');
        $page = $this->request->query('page') ?? '1';
        if (!ctype_digit($page) || strlen($page) > 5) throw new HttpException('Trang danh sách repo không hợp lệ.', 400);
        return (new \App\GitHub\Discovery\GetProfile($this->githubDiscovery ?? new \App\GitHub\Discovery\DiscoveryRepository()))->run($this->request->query('login') ?? '', (int) $page);
    }

    public function githubPushStatus(): array
    {
        $this->request->requireMethod('GET');
        $repository = $this->repository();
        $target = (new \App\GitHub\ResolveGitHubPushTarget())->run($repository, $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', false);
        return ['preview' => (new \App\Git\Push\ReadPushPreview($repository))->run($target['url'], $target['remote'], $this->request->query('branch'), selection: true)];
    }

    private function collaboratorRepository(): \App\GitHub\Collaborators\CollaboratorRepository
    {
        return new \App\GitHub\Collaborators\CollaboratorRepository($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    public function githubCollaborators(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Collaborators\ListCollaborators($this->collaboratorRepository()))->run($this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    public function githubAddCollaborator(): array
    {
        $this->request->requireMethod('POST');
        return ['collaborator' => (new \App\GitHub\Collaborators\AddCollaborator($this->collaboratorRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('username') ?? '')];
    }

    public function githubRemoveCollaborator(): array
    {
        $this->request->requireMethod('POST');
        return (new \App\GitHub\Collaborators\RemoveCollaborator($this->collaboratorRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('username') ?? '');
    }

    public function githubCancelCollaboratorInvitation(): array
    {
        $this->request->requireMethod('POST');
        $id = $this->request->json()['id'] ?? null;
        if (!is_int($id) || $id < 1) throw new HttpException('ID lời mời phải là số nguyên dương.');
        return (new \App\GitHub\Collaborators\CancelCollaboratorInvitation($this->collaboratorRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $id);
    }

    public function githubCommits(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\History\ListCommits($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', $this->request->query('ref') ?? '',
            $this->request->query('path') ?? '', $this->request->queryIntOrNull('page') ?? 1,
            ['author' => $this->request->query('author') ?? '', 'since' => $this->request->query('since') ?? '', 'until' => $this->request->query('until') ?? '']);
    }

    public function githubHistoryOptions(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\History\GetHistoryOptions($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    public function githubCommit(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\History\GetCommit($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', $this->request->query('sha') ?? '', $this->request->queryIntOrNull('page') ?? 1);
    }

    public function githubCommitChecks(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\History\GetCommitChecks($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '', $this->request->query('sha') ?? '');
    }

    private function issueRepository(): \App\GitHub\Issues\IssueRepository
    {
        return new \App\GitHub\Issues\IssueRepository($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess());
    }

    public function githubIssues(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Issues\ListIssues($this->issueRepository()))->run($this->request->query('owner') ?? '',
            $this->request->query('repo') ?? '', $this->request->query('state') ?? 'open', $this->request->query('q') ?? '',
            $this->request->query('label') ?? '', $this->request->queryIntOrNull('page') ?? 1,
            ['author' => $this->request->query('author') ?? '', 'assignee' => $this->request->query('assignee') ?? '',
                'type' => $this->request->query('type') ?? '', 'sort' => $this->request->query('sort') ?? 'created-desc']);
    }

    public function githubIssue(): array
    {
        $this->request->requireMethod('GET');
        return ['issue' => (new \App\GitHub\Issues\GetIssue($this->issueRepository()))->run($this->request->query('owner') ?? '',
            $this->request->query('repo') ?? '', $this->request->queryIntOrNull('number') ?? 0)];
    }

    public function githubIssueOptions(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Issues\GetIssueOptions($this->issueRepository()))->run($this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    public function githubCreateIssue(): array
    {
        $this->request->requireMethod('POST');
        return ['issue' => (new \App\GitHub\Issues\CreateIssue($this->issueRepository()))->run($this->request->bodyString('owner') ?? '',
            $this->request->bodyString('repo') ?? '', $this->request->json())];
    }

    public function githubUpdateIssue(): array
    {
        $this->request->requireMethod('POST');
        $number = $this->request->json()['number'] ?? null;
        if (!is_int($number) || $number < 1) throw new HttpException('Số issue phải là số nguyên dương.');
        return ['issue' => (new \App\GitHub\Issues\UpdateIssue($this->issueRepository()))->run($this->request->bodyString('owner') ?? '',
            $this->request->bodyString('repo') ?? '', $number, $this->request->json())];
    }

    public function githubIssueActivity(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Issues\Discussion\GetIssueActivity($this->issueRepository()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '',
            $this->request->queryIntOrNull('number') ?? 0, $this->request->queryIntOrNull('page') ?? 1);
    }

    public function githubCreateIssueComment(): array
    {
        $this->request->requireMethod('POST');
        $number = $this->request->json()['number'] ?? null;
        if (!is_int($number) || $number < 1) throw new HttpException('Số issue phải là số nguyên dương.');
        return ['comment' => (new \App\GitHub\Issues\Discussion\CreateIssueComment($this->issueRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '',
            $number, $this->request->bodyString('body') ?? '')];
    }

    public function githubIssuePreview(): array
    {
        $this->request->requireMethod('POST');
        return ['html' => (new \App\GitHub\Issues\PreviewMarkdown($this->issueRepository()))->run($this->request->bodyString('owner') ?? '',
            $this->request->bodyString('repo') ?? '', $this->request->bodyString('text') ?? '')];
    }

    public function githubLabels(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Labels\ListLabels($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    public function githubCreateLabel(): array
    {
        $this->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\CreateLabel($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('name') ?? '',
            $this->request->bodyString('color') ?? '', $this->request->bodyString('description') ?? '')];
    }

    public function githubUpdateLabel(): array
    {
        $this->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\UpdateLabel($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('original') ?? '',
            $this->request->bodyString('name') ?? '', $this->request->bodyString('color') ?? '', $this->request->bodyString('description') ?? '', $this->request->bodyBool('archived'))];
    }

    public function githubDeleteLabel(): array
    {
        $this->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\DeleteLabel($this->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('name') ?? '')];
    }

    public function githubBranches(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\Branches\ListBranches($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->query('owner') ?? '', $this->request->query('repo') ?? '');
    }

    public function githubCreateBranch(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\CreateBranch($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '',
            $this->request->bodyString('name') ?? '', $this->request->bodyString('source') ?? '')];
    }

    public function githubMergeBranches(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\MergeBranches($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '',
            $this->request->bodyString('source') ?? '', $this->request->bodyString('target') ?? '')];
    }

    public function githubRenameBranch(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\RenameBranch($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '',
            $this->request->bodyString('name') ?? '', $this->request->bodyString('newName') ?? '')];
    }

    public function githubDeleteBranch(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\DeleteBranch($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('name') ?? '')];
    }

    public function githubSetDefaultBranch(): array
    {
        $this->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\SetDefaultBranch($this->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', $this->request->bodyString('name') ?? '')];
    }

    public function githubPushPreview(): array
    {
        $this->request->requireMethod('POST');
        $repository = $this->repository();
        $target = (new \App\GitHub\ResolveGitHubPushTarget())->run($repository, $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', true);
        return ['preview' => (new \App\Git\Push\ReadPushPreview($repository))->run($target['url'], $target['remote'], $this->request->bodyString('branch'), true, $target['env'], true)];
    }

    public function githubPush(): array
    {
        $this->request->requireMethod('POST');
        $repository = $this->repository();
        $target = (new \App\GitHub\ResolveGitHubPushTarget())->run($repository, $this->request->bodyString('owner') ?? '', $this->request->bodyString('repo') ?? '', true);
        if (array_key_exists('files', $this->request->json())) {
            return ['push' => (new \App\Git\Push\PushSelectedFiles($repository))->run($target['url'], $target['remote'],
                $this->request->bodyString('branch') ?? '', $this->request->bodyString('head') ?? '', $this->request->bodyString('target') ?? '',
                $this->request->bodyStringList('files'), $this->request->bodyString('message') ?? '', $target['env'])];
        }
        return ['push' => (new \App\Git\Push\PushCommits($repository))->run($target['url'], $target['remote'],
            $this->request->bodyString('branch') ?? '', $this->request->bodyString('head') ?? '', $this->request->bodyString('target') ?? '', $target['env'], $this->request->bodyString('message'))];
    }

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

    public function githubRepoOptions(): array
    {
        $this->request->requireMethod('GET');
        return (new \App\GitHub\GetGitHubRepositoryOptions())->run();
    }

    /**
     * GET /api/github/repo?owner=...&repo=...&ref=...&path=... — xem trang chi tiết repository GitHub.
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
     * GET /api/github/file?owner=...&repo=...&path=...&ref=... — đọc nội dung một tệp trong repository GitHub.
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
     * POST /api/github/clone — tự động git clone nhánh đang xem vào thư mục Downloads (hoặc targetDir nếu chỉ định).
     *
     * @return array<string, mixed>
     */
    public function githubClone(): array
    {
        $this->request->requireMethod('POST');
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
     * Tìm (hoặc tự tạo) thư mục Downloads trong vùng được PathGuard cho phép để lưu repo clone.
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
            if (is_dir($dir)) {
                try {
                    return $this->guard->resolve($dir);
                } catch (DirectoryException) {
                    continue;
                }
            }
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

        return $this->guard->resolve($this->defaultCwd);
    }

    /**
     * GET /api/github/zip?owner=...&repo=...&ref=... — tải tệp ZIP của nhánh đang xem (`<repo>-<nhánh>.zip`).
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

    private function githubAuth(): AuthenticateGitHub
    {
        return $this->github ?? new AuthenticateGitHub();
    }

    // Lấy thư mục người dùng đang chọn (không chọn thì dùng thư mục chạy máy chủ),
    // và nhờ người gác cổng kiểm tra nó nằm trong vùng được phép.
    private function directory(): string
    {
        return $this->guard->resolve($this->request->cwd() ?? $this->defaultCwd);
    }

    // Như trên, rồi tạo đối tượng repo (tự báo lỗi nếu thư mục chưa phải repo git).
    private function repository(): GitRepository
    {
        return new GitRepository($this->runner, $this->directory());
    }
}
