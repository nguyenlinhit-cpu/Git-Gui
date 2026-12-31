<?php

declare(strict_types=1);

namespace App\Http;

use App\Git\GitLocator;
use App\Git\GitRunner;
use App\GitHub\Auth\AuthenticateGitHub;
use App\GitHub\Repository\ListGitHubRepositories;
use App\GitHub\Repository\ReadGitHubRepository;
use App\Machine\Directories\PathGuard;

// Keeps the existing route and action interface while endpoints live in their domains.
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

    public function check(): array
    {
        return (new \App\Http\Git\EnvironmentController($this->context))->check();
    }

    public function explorer(): array
    {
        return (new \App\Http\Git\FilesController($this->context))->explorer();
    }

    public function saveFile(): array
    {
        return (new \App\Http\Git\FilesController($this->context))->saveFile();
    }

    public function restore(): array
    {
        return (new \App\Http\Git\FilesController($this->context))->restore();
    }

    public function browse(): array
    {
        return (new \App\Http\Machine\DirectoriesController($this->context))->browse();
    }

    public function pickFolder(): array
    {
        return (new \App\Http\Machine\DirectoriesController($this->context))->pickFolder();
    }

    public function init(): array
    {
        return (new \App\Http\Git\EnvironmentController($this->context))->init();
    }

    public function identity(): array
    {
        return (new \App\Http\Git\EnvironmentController($this->context))->identity();
    }

    public function status(): array
    {
        return (new \App\Http\Git\WorkingTreeController($this->context))->status();
    }

    public function add(): array
    {
        return (new \App\Http\Git\WorkingTreeController($this->context))->add();
    }

    public function commit(): array
    {
        return (new \App\Http\Git\WorkingTreeController($this->context))->commit();
    }

    public function log(): array
    {
        return (new \App\Http\Git\HistoryController($this->context))->log();
    }

    public function diff(): array
    {
        return (new \App\Http\Git\HistoryController($this->context))->diff();
    }

    public function blame(): array
    {
        return (new \App\Http\Git\HistoryController($this->context))->blame();
    }

    public function analysisDemo(): array
    {
        return (new \App\Http\CodeAnalysis\AnalysisController($this->context))->analysisDemo();
    }

    public function analysisScan(): array
    {
        return (new \App\Http\CodeAnalysis\AnalysisController($this->context))->analysisScan();
    }

    public function analysisAnalyze(): array
    {
        return (new \App\Http\CodeAnalysis\AnalysisController($this->context))->analysisAnalyze();
    }

    public function analysisExport(): array
    {
        return (new \App\Http\CodeAnalysis\AnalysisController($this->context))->analysisExport();
    }

    public function githubStatus(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubStatus();
    }

    public function githubLogin(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubLogin();
    }

    public function githubLogout(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubLogout();
    }

    public function githubHistoryOptions(): array
    {
        return (new \App\Http\GitHub\History\HistoryController($this->context))->githubHistoryOptions();
    }

    public function githubCommit(): array
    {
        return (new \App\Http\GitHub\History\HistoryController($this->context))->githubCommit();
    }

    public function githubCommitChecks(): array
    {
        return (new \App\Http\GitHub\History\HistoryController($this->context))->githubCommitChecks();
    }

    public function githubCommits(): array
    {
        return (new \App\Http\GitHub\History\HistoryController($this->context))->githubCommits();
    }

    public function githubRepos(): array
    {
        return (new \App\Http\GitHub\Repositories\RepositoriesController($this->context))->githubRepos();
    }

    public function githubDiscover(): array
    {
        return (new \App\Http\GitHub\Discovery\DiscoveryController($this->context))->githubDiscover();
    }

    public function githubProfile(): array
    {
        return (new \App\Http\GitHub\Discovery\DiscoveryController($this->context))->githubProfile();
    }

    public function githubIssues(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubIssues();
    }

    public function githubIssue(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubIssue();
    }

    public function githubIssueOptions(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubIssueOptions();
    }

    public function githubCreateIssue(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubCreateIssue();
    }

    public function githubUpdateIssue(): array
    {
        return (new \App\Http\GitHub\Issues\IssuesController($this->context))->githubUpdateIssue();
    }

    public function githubIssueActivity(): array
    {
        return (new \App\Http\GitHub\Issues\DiscussionController($this->context))->githubIssueActivity();
    }

    public function githubCreateIssueComment(): array
    {
        return (new \App\Http\GitHub\Issues\DiscussionController($this->context))->githubCreateIssueComment();
    }

    public function githubIssuePreview(): array
    {
        return (new \App\Http\GitHub\Issues\DiscussionController($this->context))->githubIssuePreview();
    }

    public function githubLabels(): array
    {
        return (new \App\Http\GitHub\Labels\LabelsController($this->context))->githubLabels();
    }

    public function githubCreateLabel(): array
    {
        return (new \App\Http\GitHub\Labels\LabelsController($this->context))->githubCreateLabel();
    }

    public function githubUpdateLabel(): array
    {
        return (new \App\Http\GitHub\Labels\LabelsController($this->context))->githubUpdateLabel();
    }

    public function githubDeleteLabel(): array
    {
        return (new \App\Http\GitHub\Labels\LabelsController($this->context))->githubDeleteLabel();
    }

    public function githubCollaborators(): array
    {
        return (new \App\Http\GitHub\Collaborators\CollaboratorsController($this->context))->githubCollaborators();
    }

    public function githubAddCollaborator(): array
    {
        return (new \App\Http\GitHub\Collaborators\CollaboratorsController($this->context))->githubAddCollaborator();
    }

    public function githubRemoveCollaborator(): array
    {
        return (new \App\Http\GitHub\Collaborators\CollaboratorsController($this->context))->githubRemoveCollaborator();
    }

    public function githubCancelCollaboratorInvitation(): array
    {
        return (new \App\Http\GitHub\Collaborators\CollaboratorsController($this->context))->githubCancelCollaboratorInvitation();
    }

    public function githubBranches(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubBranches();
    }

    public function githubCreateBranch(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubCreateBranch();
    }

    public function githubMergeBranches(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubMergeBranches();
    }

    public function githubRenameBranch(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubRenameBranch();
    }

    public function githubDeleteBranch(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubDeleteBranch();
    }

    public function githubSetDefaultBranch(): array
    {
        return (new \App\Http\GitHub\Branches\BranchesController($this->context))->githubSetDefaultBranch();
    }

    public function githubPushStatus(): array
    {
        return (new \App\Http\GitHub\Push\PushController($this->context))->githubPushStatus();
    }

    public function githubPushPreview(): array
    {
        return (new \App\Http\GitHub\Push\PushController($this->context))->githubPushPreview();
    }

    public function githubPush(): array
    {
        return (new \App\Http\GitHub\Push\PushController($this->context))->githubPush();
    }

    public function githubCreate(): array
    {
        return (new \App\Http\GitHub\Repositories\RepositoriesController($this->context))->githubCreate();
    }

    public function githubRepoOptions(): array
    {
        return (new \App\Http\GitHub\Repositories\RepositoriesController($this->context))->githubRepoOptions();
    }

    public function githubForkOptions(): array
    {
        return (new \App\Http\GitHub\Forks\ForksController($this->context))->githubForkOptions();
    }

    public function githubCreateFork(): array
    {
        return (new \App\Http\GitHub\Forks\ForksController($this->context))->githubCreateFork();
    }

    public function githubForkStatus(): array
    {
        return (new \App\Http\GitHub\Forks\ForksController($this->context))->githubForkStatus();
    }

    public function githubRepo(): array
    {
        return (new \App\Http\GitHub\Repository\RepositoryController($this->context))->githubRepo();
    }

    public function githubFile(): array
    {
        return (new \App\Http\GitHub\Repository\RepositoryController($this->context))->githubFile();
    }

    public function githubClone(): array
    {
        return (new \App\Http\GitHub\Repository\DownloadController($this->context))->githubClone();
    }

    public function githubZip(): array
    {
        return (new \App\Http\GitHub\Repository\DownloadController($this->context))->githubZip();
    }

    public function githubDeviceStart(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubDeviceStart();
    }

    public function githubDevicePoll(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubDevicePoll();
    }

    public function githubDeviceCancel(): array
    {
        return (new \App\Http\GitHub\AuthController($this->context))->githubDeviceCancel();
    }
}
