<?php
/**
 * Làm gì: Nhận yêu cầu liệt kê hoặc tạo kho GitHub cùng các lựa chọn cần thiết.
 * Dùng đến:
 * - backend/src/GitHub/Repository/ListGitHubRepositories.php: lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
 * - backend/src/GitHub/Repository/CreateGitHubRepository.php: tạo kho GitHub mới với mô tả, quyền xem và các tệp mẫu được chọn.
 * - backend/src/GitHub/Repository/GetGitHubRepositoryOptions.php: đọc các mẫu bỏ qua tệp và giấy phép mà GitHub cho phép chọn khi tạo kho.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Repositories;

use App\GitHub\Repository\ListGitHubRepositories;
use App\Http\EndpointController;

final class RepositoriesController extends EndpointController
{
    public const ROUTES = [
        '/api/github/repos' => 'githubRepos',
        '/api/github/create' => 'githubCreate',
        '/api/github/repo-options' => 'githubRepoOptions',
    ];

    /**
     * Làm gì: Nhận yêu cầu liệt kê các kho GitHub có thể xem.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng liệt kê các kho GitHub có thể xem.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Repository/ListGitHubRepositories.php: lấy danh sách kho mà tài khoản GitHub đang đăng nhập có thể xem.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubRepos(): array
    {
        $this->context->request->requireMethod('GET');
        $service = $this->context->githubRepos ?? new ListGitHubRepositories();

        return ['repos' => $service->run()];
    }

    /**
     * Làm gì: Nhận yêu cầu tạo kho GitHub mới.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tạo kho GitHub mới.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Repository/CreateGitHubRepository.php: tạo kho GitHub mới với mô tả, quyền xem và các tệp mẫu được chọn.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCreate(): array
    {
        $this->context->request->requireMethod('POST');
        return ['repository' => ($this->context->githubRepoCreator ?? new \App\GitHub\Repository\CreateGitHubRepository())->run(
            $this->context->request->bodyString('name') ?? '',
            $this->context->request->bodyString('description') ?? '',
            $this->context->request->bodyBool('private'),
            $this->context->request->bodyBool('readme'),
            $this->context->request->bodyString('gitignore') ?? '',
            $this->context->request->bodyString('license') ?? '',
            $this->context->request->bodyString('hash') ?? 'sha1',
        )];
    }

    /**
     * Làm gì: Nhận yêu cầu xem các tệp mẫu khi tạo kho GitHub.
     */
    public function githubRepoOptions(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Repository\GetGitHubRepositoryOptions())->run();
    }
}
