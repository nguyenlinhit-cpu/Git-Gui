<?php
/**
 * Làm gì: Nhận yêu cầu xem, tạo, gộp, đổi tên hoặc xóa nhánh trên GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Branches/ListBranches.php: lấy danh sách nhánh cùng quyền thao tác để hiển thị trên giao diện.
 * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 * - backend/src/GitHub/Branches/CreateBranch.php: tạo nhánh GitHub mới từ bản lưu đầu của nhánh nguồn.
 * - backend/src/GitHub/Branches/MergeBranches.php: gộp thay đổi từ nhánh nguồn vào nhánh đích trên GitHub.
 * - backend/src/GitHub/Branches/RenameBranch.php: đổi tên một nhánh GitHub sau khi kiểm tra quyền và tên mới.
 * - backend/src/GitHub/Branches/DeleteBranch.php: xóa một nhánh GitHub sau khi kiểm tra quyền và tránh xóa nhánh mặc định.
 * - backend/src/GitHub/Branches/SetDefaultBranch.php: chọn một nhánh đang có làm nhánh mặc định của kho GitHub.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Branches;

use App\Http\EndpointController;

final class BranchesController extends EndpointController
{
    public const ROUTES = [
        '/api/github/branches' => 'githubBranches',
        '/api/github/branches/create' => 'githubCreateBranch',
        '/api/github/branches/merge' => 'githubMergeBranches',
        '/api/github/branches/rename' => 'githubRenameBranch',
        '/api/github/branches/delete' => 'githubDeleteBranch',
        '/api/github/branches/default' => 'githubSetDefaultBranch',
    ];

    /**
     * Làm gì: Nhận yêu cầu liệt kê các nhánh GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng liệt kê các nhánh GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Branches/ListBranches.php: lấy danh sách nhánh cùng quyền thao tác để hiển thị trên giao diện.
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubBranches(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Branches\ListBranches($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    /**
     * Làm gì: Nhận yêu cầu tạo nhánh GitHub mới.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tạo nhánh GitHub mới.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Branches/CreateBranch.php: tạo nhánh GitHub mới từ bản lưu đầu của nhánh nguồn.
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCreateBranch(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\CreateBranch($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '',
            $this->context->request->bodyString('name') ?? '', $this->context->request->bodyString('source') ?? '')];
    }

    /**
     * Làm gì: Nhận yêu cầu gộp nhánh nguồn vào nhánh đích.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng gộp nhánh nguồn vào nhánh đích.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Branches/MergeBranches.php: gộp thay đổi từ nhánh nguồn vào nhánh đích trên GitHub.
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubMergeBranches(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\MergeBranches($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '',
            $this->context->request->bodyString('source') ?? '', $this->context->request->bodyString('target') ?? '')];
    }

    /**
     * Làm gì: Nhận yêu cầu đổi tên nhánh GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng đổi tên nhánh GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Branches/RenameBranch.php: đổi tên một nhánh GitHub sau khi kiểm tra quyền và tên mới.
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubRenameBranch(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\RenameBranch($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '',
            $this->context->request->bodyString('name') ?? '', $this->context->request->bodyString('newName') ?? '')];
    }

    /**
     * Làm gì: Nhận yêu cầu xóa nhánh GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xóa nhánh GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Branches/DeleteBranch.php: xóa một nhánh GitHub sau khi kiểm tra quyền và tránh xóa nhánh mặc định.
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubDeleteBranch(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\DeleteBranch($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('name') ?? '')];
    }

    /**
     * Làm gì: Nhận yêu cầu đổi nhánh mặc định của kho GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng đổi nhánh mặc định của kho GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Branches/SetDefaultBranch.php: chọn một nhánh đang có làm nhánh mặc định của kho GitHub.
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubSetDefaultBranch(): array
    {
        $this->context->request->requireMethod('POST');
        return ['branch' => (new \App\GitHub\Branches\SetDefaultBranch($this->context->githubBranchRepository ?? new \App\GitHub\Branches\BranchRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('name') ?? '')];
    }
}
