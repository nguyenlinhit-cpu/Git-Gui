<?php
/**
 * Làm gì: Giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * Dùng đến:
 * - backend/src/GitHub/Auth/AuthenticateGitHub.php: quản lý đăng nhập, đăng xuất và thông tin tài khoản GitHub đang dùng.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
 */


declare(strict_types=1);

namespace App\Http;

use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\GitHub\Auth\AuthenticateGitHub;
use App\GitHub\Repository\ListGitHubRepositories;
use App\GitHub\Repository\ReadGitHubRepository;
use App\Machine\Directories\PathGuard;

final class ApiContext
{
    /**
     * Làm gì: Giữ các phần xử lý và giới hạn thư mục của lần nhận yêu cầu này.
     */
    public function __construct(
        public readonly Request $request,
        public readonly PathGuard $guard,
        public readonly GitLocator $locator,
        public readonly GitRunner $runner,
        public readonly string $defaultCwd,
        public readonly ?AuthenticateGitHub $github = null,
        public readonly ?ListGitHubRepositories $githubRepos = null,
        public readonly ?ReadGitHubRepository $githubRepoReader = null,
        public readonly ?\App\GitHub\Repository\CreateGitHubRepository $githubRepoCreator = null,
        public readonly ?\App\GitHub\Branches\BranchRepository $githubBranchRepository = null,
        public readonly ?\App\GitHub\Repository\RepositoryAccess $githubRepositoryAccess = null,
        public readonly ?\App\GitHub\Discovery\DiscoveryRepository $githubDiscovery = null,
        public readonly ?\App\GitHub\Forks\ForkRepository $githubForks = null,
    ) {
    }

    /**
     * Làm gì: Dùng phần đăng nhập đã có hoặc chuẩn bị phần đăng nhập GitHub mặc định.
     */
    public function githubAuth(): AuthenticateGitHub
    {
        return $this->github ?? new AuthenticateGitHub();
    }

    /**
     * Làm gì: Lấy thư mục làm việc hiện tại sau khi kiểm tra nằm trong vùng được phép.
     */
    public function directory(): string
    {
        return $this->guard->resolve($this->request->cwd() ?? $this->defaultCwd);
    }

    /**
     * Làm gì: Mở kho Git tại thư mục làm việc đã được kiểm tra.
     */
    public function repository(): GitRepository
    {
        return new GitRepository($this->runner, $this->directory());
    }
}
