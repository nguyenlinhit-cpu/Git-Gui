<?php
/**
 * Làm gì: Chuyển yêu cầu từ giao diện đến đúng nhóm Git, GitHub, phân tích mã nguồn hoặc chọn thư mục.
 * Dùng đến:
 * - backend/src/Http/Git/EnvironmentController.php: nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 * - backend/src/Http/Git/WorkingTreeController.php: nhận yêu cầu xem thay đổi, chọn tệp và tạo bản lưu bằng Git.
 * - backend/src/Http/Git/HistoryController.php: nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
 * - backend/src/Http/Git/FilesController.php: nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 * - backend/src/Http/Machine/DirectoriesController.php: nhận yêu cầu duyệt hoặc chọn thư mục được phép trên máy.
 * - backend/src/Http/CodeAnalysis/AnalysisController.php: nhận yêu cầu quét mã nguồn, tạo sơ đồ và tải bản sơ đồ xem ngoại tuyến.
 * - backend/src/Http/GitHub/AuthController.php: nhận yêu cầu đăng nhập, đăng xuất và kiểm tra tài khoản GitHub.
 * - backend/src/Http/GitHub/Repositories/RepositoriesController.php: nhận yêu cầu liệt kê hoặc tạo kho GitHub cùng các lựa chọn cần thiết.
 * - backend/src/Http/GitHub/Discovery/DiscoveryController.php: nhận yêu cầu tìm kho, tìm tài khoản và xem trang cá nhân GitHub.
 * - backend/src/Http/GitHub/Forks/ForksController.php: nhận yêu cầu tạo bản sao kho của người khác trên GitHub và theo dõi lúc tạo xong.
 * - backend/src/Http/GitHub/Collaborators/CollaboratorsController.php: nhận yêu cầu xem và thay đổi người được cộng tác trong kho GitHub.
 * - backend/src/Http/GitHub/History/HistoryController.php: nhận yêu cầu xem lịch sử, chi tiết bản lưu và kết quả kiểm tra trên GitHub.
 * - backend/src/Http/GitHub/Issues/IssuesController.php: nhận yêu cầu xem, tạo hoặc sửa các việc cần giải quyết trên GitHub.
 * - backend/src/Http/GitHub/Issues/DiscussionController.php: nhận yêu cầu xem trao đổi, đăng bình luận và xem trước bài viết trên GitHub.
 * - backend/src/Http/GitHub/Labels/LabelsController.php: nhận yêu cầu xem, tạo, sửa hoặc xóa nhãn dùng để phân loại công việc.
 * - backend/src/Http/GitHub/Branches/BranchesController.php: nhận yêu cầu xem, tạo, gộp, đổi tên hoặc xóa nhánh trên GitHub.
 * - backend/src/Http/GitHub/Push/PushController.php: nhận yêu cầu xem trước và gửi các tệp đã lưu từ máy lên GitHub.
 * - backend/src/Http/GitHub/Repository/RepositoryController.php: nhận yêu cầu xem kho GitHub và đọc một tệp trong kho đó.
 * - backend/src/Http/GitHub/Repository/DownloadController.php: nhận yêu cầu tải kho GitHub về máy dưới dạng kho Git hoặc tệp nén.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 */


declare(strict_types=1);

namespace App\Http;

use App\Git\GitLocator;
use App\Git\GitRunner;
use App\GitHub\Auth\AuthenticateGitHub;
use App\GitHub\Repository\ListGitHubRepositories;
use App\GitHub\Repository\ReadGitHubRepository;
use App\Machine\Directories\PathGuard;


final class ApiController
{
    public const ROUTES = [
        ...\App\Http\Git\EnvironmentController::ROUTES,
        ...\App\Http\Git\WorkingTreeController::ROUTES,
        ...\App\Http\Git\HistoryController::ROUTES,
        ...\App\Http\Git\FilesController::ROUTES,
        ...\App\Http\Machine\DirectoriesController::ROUTES,
        ...\App\Http\CodeAnalysis\AnalysisController::ROUTES,
        ...\App\Http\GitHub\AuthController::ROUTES,
        ...\App\Http\GitHub\Repositories\RepositoriesController::ROUTES,
        ...\App\Http\GitHub\Discovery\DiscoveryController::ROUTES,
        ...\App\Http\GitHub\Forks\ForksController::ROUTES,
        ...\App\Http\GitHub\Collaborators\CollaboratorsController::ROUTES,
        ...\App\Http\GitHub\History\HistoryController::ROUTES,
        ...\App\Http\GitHub\Issues\IssuesController::ROUTES,
        ...\App\Http\GitHub\Issues\DiscussionController::ROUTES,
        ...\App\Http\GitHub\Labels\LabelsController::ROUTES,
        ...\App\Http\GitHub\Branches\BranchesController::ROUTES,
        ...\App\Http\GitHub\Push\PushController::ROUTES,
        ...\App\Http\GitHub\Repository\RepositoryController::ROUTES,
        ...\App\Http\GitHub\Repository\DownloadController::ROUTES,
    ];

    private readonly ApiContext $context;

    /**
     * Làm gì: Gom các phần hỗ trợ để chuyển yêu cầu đến đúng chức năng.
     */
    public function __construct(
        Request $request,
        PathGuard $guard,
        GitLocator $locator,
        GitRunner $runner,
        string $defaultCwd,
        ?AuthenticateGitHub $github = null,
        ?ListGitHubRepositories $githubRepos = null,
        ?ReadGitHubRepository $githubRepoReader = null,
        ?\App\GitHub\Repository\CreateGitHubRepository $githubRepoCreator = null,
        ?\App\GitHub\Branches\BranchRepository $githubBranchRepository = null,
        ?\App\GitHub\Repository\RepositoryAccess $githubRepositoryAccess = null,
        ?\App\GitHub\Discovery\DiscoveryRepository $githubDiscovery = null,
        ?\App\GitHub\Forks\ForkRepository $githubForks = null,
    ) {
        $this->context = new ApiContext($request, $guard, $locator, $runner, $defaultCwd, $github, $githubRepos, $githubRepoReader, $githubRepoCreator, $githubBranchRepository, $githubRepositoryAccess, $githubDiscovery, $githubForks);
    }

    /**
     * Làm gì: Chuyển yêu cầu kiểm tra Git và thư mục đang mở sang đúng phần xử lý.
     */
    public function check(): array
    {
        return (new \App\Http\Git\EnvironmentController($this->context))->check();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem danh sách hoặc nội dung tệp trong kho Git sang đúng phần xử lý.
     */
    public function explorer(): array
    {
        return (new \App\Http\Git\FilesController($this->context))->explorer();
    }

    /**
     * Làm gì: Chuyển yêu cầu lưu tệp đã chỉnh sửa sang đúng phần xử lý.
     */
    public function saveFile(): array
    {
        return (new \App\Http\Git\FilesController($this->context))->saveFile();
    }

    /**
     * Làm gì: Chuyển yêu cầu khôi phục tệp về bản lưu được chọn sang đúng phần xử lý.
     */
    public function restore(): array
    {
        return (new \App\Http\Git\FilesController($this->context))->restore();
    }

    /**
     * Làm gì: Chuyển yêu cầu duyệt thư mục trên máy sang đúng phần xử lý.
     */
    public function browse(): array
    {
        return (new \App\Http\Machine\DirectoriesController($this->context))->browse();
    }

    /**
     * Làm gì: Chuyển yêu cầu mở hộp chọn thư mục sang đúng phần xử lý.
     */
    public function pickFolder(): array
    {
        return (new \App\Http\Machine\DirectoriesController($this->context))->pickFolder();
    }

    /**
     * Làm gì: Chuyển yêu cầu tạo kho Git mới sang đúng phần xử lý.
     */
    public function init(): array
    {
        return (new \App\Http\Git\EnvironmentController($this->context))->init();
    }

    /**
     * Làm gì: Chuyển yêu cầu đọc hoặc lưu tên và email người tạo bản lưu sang đúng phần xử lý.
     */
    public function identity(): array
    {
        return (new \App\Http\Git\EnvironmentController($this->context))->identity();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem các tệp đang thay đổi sang đúng phần xử lý.
     */
    public function status(): array
    {
        return (new \App\Http\Git\WorkingTreeController($this->context))->status();
    }

    /**
     * Làm gì: Chuyển yêu cầu chọn thay đổi để chuẩn bị tạo bản lưu sang đúng phần xử lý.
     */
    public function add(): array
    {
        return (new \App\Http\Git\WorkingTreeController($this->context))->add();
    }

    /**
     * Làm gì: Chuyển yêu cầu tạo bản lưu Git mới sang đúng phần xử lý.
     */
    public function commit(): array
    {
        return (new \App\Http\Git\WorkingTreeController($this->context))->commit();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem lịch sử bản lưu Git sang đúng phần xử lý.
     */
    public function log(): array
    {
        return (new \App\Http\Git\HistoryController($this->context))->log();
    }

    /**
     * Làm gì: Chuyển yêu cầu so sánh nội dung thay đổi sang đúng phần xử lý.
     */
    public function diff(): array
    {
        return (new \App\Http\Git\HistoryController($this->context))->diff();
    }

    /**
     * Làm gì: Chuyển yêu cầu tìm người sửa từng dòng sang đúng phần xử lý.
     */
    public function blame(): array
    {
        return (new \App\Http\Git\HistoryController($this->context))->blame();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem sơ đồ dự án mẫu sang đúng phần xử lý.
     */
    public function analysisDemo(): array
    {
        return (new \App\Http\CodeAnalysis\AnalysisController($this->context))->analysisDemo();
    }

    /**
     * Làm gì: Chuyển yêu cầu quét thư mục và dựng sơ đồ mã nguồn sang đúng phần xử lý.
     */
    public function analysisScan(): array
    {
        return (new \App\Http\CodeAnalysis\AnalysisController($this->context))->analysisScan();
    }

    /**
     * Làm gì: Chuyển yêu cầu dựng sơ đồ từ các tệp được gửi lên sang đúng phần xử lý.
     */
    public function analysisAnalyze(): array
    {
        return (new \App\Http\CodeAnalysis\AnalysisController($this->context))->analysisAnalyze();
    }

    /**
     * Làm gì: Chuyển yêu cầu tạo bản sơ đồ xem ngoại tuyến sang đúng phần xử lý.
     */
    public function analysisExport(): array
    {
        return (new \App\Http\CodeAnalysis\AnalysisController($this->context))->analysisExport();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem tài khoản GitHub đang đăng nhập sang đúng phần xử lý.
     */
    public function githubStatus(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubStatus();
    }

    /**
     * Làm gì: Chuyển yêu cầu đăng nhập GitHub bằng mã truy cập sang đúng phần xử lý.
     */
    public function githubLogin(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubLogin();
    }

    /**
     * Làm gì: Chuyển yêu cầu đăng xuất GitHub sang đúng phần xử lý.
     */
    public function githubLogout(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubLogout();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem các lựa chọn lọc lịch sử GitHub sang đúng phần xử lý.
     */
    public function githubHistoryOptions(): array
    {
        return (new \App\Http\GitHub\History\HistoryController($this->context))->githubHistoryOptions();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem chi tiết một bản lưu GitHub sang đúng phần xử lý.
     */
    public function githubCommit(): array
    {
        return (new \App\Http\GitHub\History\HistoryController($this->context))->githubCommit();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem kết quả kiểm tra tự động của bản lưu GitHub sang đúng phần xử lý.
     */
    public function githubCommitChecks(): array
    {
        return (new \App\Http\GitHub\History\HistoryController($this->context))->githubCommitChecks();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem lịch sử bản lưu trên GitHub sang đúng phần xử lý.
     */
    public function githubCommits(): array
    {
        return (new \App\Http\GitHub\History\HistoryController($this->context))->githubCommits();
    }

    /**
     * Làm gì: Chuyển yêu cầu liệt kê các kho GitHub có thể xem sang đúng phần xử lý.
     */
    public function githubRepos(): array
    {
        return (new \App\Http\GitHub\Repositories\RepositoriesController($this->context))->githubRepos();
    }

    /**
     * Làm gì: Chuyển yêu cầu tìm kho hoặc tài khoản trên GitHub sang đúng phần xử lý.
     */
    public function githubDiscover(): array
    {
        return (new \App\Http\GitHub\Discovery\DiscoveryController($this->context))->githubDiscover();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem trang cá nhân và các kho công khai GitHub sang đúng phần xử lý.
     */
    public function githubProfile(): array
    {
        return (new \App\Http\GitHub\Discovery\DiscoveryController($this->context))->githubProfile();
    }

    /**
     * Làm gì: Chuyển yêu cầu tìm và liệt kê các việc cần giải quyết trên GitHub sang đúng phần xử lý.
     */
    public function githubIssues(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubIssues();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem chi tiết một việc trên GitHub sang đúng phần xử lý.
     */
    public function githubIssue(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubIssue();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem các lựa chọn khi tạo hoặc sửa công việc sang đúng phần xử lý.
     */
    public function githubIssueOptions(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubIssueOptions();
    }

    /**
     * Làm gì: Chuyển yêu cầu tạo việc cần giải quyết trên GitHub sang đúng phần xử lý.
     */
    public function githubCreateIssue(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubCreateIssue();
    }

    /**
     * Làm gì: Chuyển yêu cầu sửa nội dung hoặc trạng thái công việc sang đúng phần xử lý.
     */
    public function githubUpdateIssue(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubUpdateIssue();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem các trao đổi và sự kiện của công việc sang đúng phần xử lý.
     */
    public function githubIssueActivity(): array
    {
        return (new \App\Http\GitHub\Issues\DiscussionController($this->context))->githubIssueActivity();
    }

    /**
     * Làm gì: Chuyển yêu cầu đăng bình luận vào công việc sang đúng phần xử lý.
     */
    public function githubCreateIssueComment(): array
    {
        return (new \App\Http\GitHub\Issues\DiscussionController($this->context))->githubCreateIssueComment();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem trước nội dung bài viết sang đúng phần xử lý.
     */
    public function githubIssuePreview(): array
    {
        return (new \App\Http\GitHub\Issues\DiscussionController($this->context))->githubIssuePreview();
    }

    /**
     * Làm gì: Chuyển yêu cầu liệt kê nhãn phân loại công việc sang đúng phần xử lý.
     */
    public function githubLabels(): array
    {
        return (new \App\Http\GitHub\Labels\LabelsController($this->context))->githubLabels();
    }

    /**
     * Làm gì: Chuyển yêu cầu tạo nhãn mới sang đúng phần xử lý.
     */
    public function githubCreateLabel(): array
    {
        return (new \App\Http\GitHub\Labels\LabelsController($this->context))->githubCreateLabel();
    }

    /**
     * Làm gì: Chuyển yêu cầu sửa một nhãn đang có sang đúng phần xử lý.
     */
    public function githubUpdateLabel(): array
    {
        return (new \App\Http\GitHub\Labels\LabelsController($this->context))->githubUpdateLabel();
    }

    /**
     * Làm gì: Chuyển yêu cầu xóa nhãn khỏi kho GitHub sang đúng phần xử lý.
     */
    public function githubDeleteLabel(): array
    {
        return (new \App\Http\GitHub\Labels\LabelsController($this->context))->githubDeleteLabel();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem người cộng tác và lời mời đang chờ sang đúng phần xử lý.
     */
    public function githubCollaborators(): array
    {
        return (new \App\Http\GitHub\Collaborators\CollaboratorsController($this->context))->githubCollaborators();
    }

    /**
     * Làm gì: Chuyển yêu cầu mời người cộng tác vào kho GitHub sang đúng phần xử lý.
     */
    public function githubAddCollaborator(): array
    {
        return (new \App\Http\GitHub\Collaborators\CollaboratorsController($this->context))->githubAddCollaborator();
    }

    /**
     * Làm gì: Chuyển yêu cầu gỡ người cộng tác khỏi kho GitHub sang đúng phần xử lý.
     */
    public function githubRemoveCollaborator(): array
    {
        return (new \App\Http\GitHub\Collaborators\CollaboratorsController($this->context))->githubRemoveCollaborator();
    }

    /**
     * Làm gì: Chuyển yêu cầu hủy lời mời cộng tác sang đúng phần xử lý.
     */
    public function githubCancelCollaboratorInvitation(): array
    {
        return (new \App\Http\GitHub\Collaborators\CollaboratorsController($this->context))->githubCancelCollaboratorInvitation();
    }

    /**
     * Làm gì: Chuyển yêu cầu liệt kê các nhánh GitHub sang đúng phần xử lý.
     */
    public function githubBranches(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubBranches();
    }

    /**
     * Làm gì: Chuyển yêu cầu tạo nhánh GitHub mới sang đúng phần xử lý.
     */
    public function githubCreateBranch(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubCreateBranch();
    }

    /**
     * Làm gì: Chuyển yêu cầu gộp nhánh nguồn vào nhánh đích sang đúng phần xử lý.
     */
    public function githubMergeBranches(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubMergeBranches();
    }

    /**
     * Làm gì: Chuyển yêu cầu đổi tên nhánh GitHub sang đúng phần xử lý.
     */
    public function githubRenameBranch(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubRenameBranch();
    }

    /**
     * Làm gì: Chuyển yêu cầu xóa nhánh GitHub sang đúng phần xử lý.
     */
    public function githubDeleteBranch(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubDeleteBranch();
    }

    /**
     * Làm gì: Chuyển yêu cầu đổi nhánh mặc định của kho GitHub sang đúng phần xử lý.
     */
    public function githubSetDefaultBranch(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubSetDefaultBranch();
    }

    /**
     * Làm gì: Chuyển yêu cầu kiểm tra khả năng gửi thay đổi lên GitHub sang đúng phần xử lý.
     */
    public function githubPushStatus(): array
    {
        return (new \App\Http\GitHub\Push\PushController($this->context))->githubPushStatus();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem trước tệp và nhánh sẽ nhận thay đổi sang đúng phần xử lý.
     */
    public function githubPushPreview(): array
    {
        return (new \App\Http\GitHub\Push\PushController($this->context))->githubPushPreview();
    }

    /**
     * Làm gì: Chuyển yêu cầu gửi các tệp được chọn lên GitHub sang đúng phần xử lý.
     */
    public function githubPush(): array
    {
        return (new \App\Http\GitHub\Push\PushController($this->context))->githubPush();
    }

    /**
     * Làm gì: Chuyển yêu cầu tạo kho GitHub mới sang đúng phần xử lý.
     */
    public function githubCreate(): array
    {
        return (new \App\Http\GitHub\Repositories\RepositoriesController($this->context))->githubCreate();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem các tệp mẫu khi tạo kho GitHub sang đúng phần xử lý.
     */
    public function githubRepoOptions(): array
    {
        return (new \App\Http\GitHub\Repositories\RepositoriesController($this->context))->githubRepoOptions();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem nơi có thể nhận bản sao kho GitHub sang đúng phần xử lý.
     */
    public function githubForkOptions(): array
    {
        return (new \App\Http\GitHub\Forks\ForksController($this->context))->githubForkOptions();
    }

    /**
     * Làm gì: Chuyển yêu cầu tạo bản sao kho GitHub của người khác sang đúng phần xử lý.
     */
    public function githubCreateFork(): array
    {
        return (new \App\Http\GitHub\Forks\ForksController($this->context))->githubCreateFork();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem bản sao kho GitHub đã sẵn sàng chưa sang đúng phần xử lý.
     */
    public function githubForkStatus(): array
    {
        return (new \App\Http\GitHub\Forks\ForksController($this->context))->githubForkStatus();
    }

    /**
     * Làm gì: Chuyển yêu cầu xem tổng quan kho GitHub và thư mục đang chọn sang đúng phần xử lý.
     */
    public function githubRepo(): array
    {
        return (new \App\Http\GitHub\Repository\RepositoryController($this->context))->githubRepo();
    }

    /**
     * Làm gì: Chuyển yêu cầu đọc một tệp trong kho GitHub sang đúng phần xử lý.
     */
    public function githubFile(): array
    {
        return (new \App\Http\GitHub\Repository\RepositoryController($this->context))->githubFile();
    }

    /**
     * Làm gì: Chuyển yêu cầu tải nhánh GitHub thành kho Git trên máy sang đúng phần xử lý.
     */
    public function githubClone(): array
    {
        return (new \App\Http\GitHub\Repository\DownloadController($this->context))->githubClone();
    }

    /**
     * Làm gì: Chuyển yêu cầu tải nhánh GitHub thành tệp nén ZIP sang đúng phần xử lý.
     */
    public function githubZip(): array
    {
        return (new \App\Http\GitHub\Repository\DownloadController($this->context))->githubZip();
    }

    /**
     * Làm gì: Chuyển yêu cầu bắt đầu đăng nhập GitHub bằng trình duyệt sang đúng phần xử lý.
     */
    public function githubDeviceStart(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubDeviceStart();
    }

    /**
     * Làm gì: Chuyển yêu cầu kiểm tra người dùng đã xác nhận đăng nhập GitHub chưa sang đúng phần xử lý.
     */
    public function githubDevicePoll(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubDevicePoll();
    }

    /**
     * Làm gì: Chuyển yêu cầu hủy lần đăng nhập GitHub đang chờ sang đúng phần xử lý.
     */
    public function githubDeviceCancel(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubDeviceCancel();
    }
}
