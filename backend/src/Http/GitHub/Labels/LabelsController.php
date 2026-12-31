<?php
/**
 * Làm gì: Nhận yêu cầu xem, tạo, sửa hoặc xóa nhãn dùng để phân loại công việc.
 * Dùng đến:
 * - backend/src/GitHub/Labels/ListLabels.php: đọc danh sách nhãn và quyền sửa nhãn trong kho GitHub.
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Labels/CreateLabel.php: tạo nhãn mới để phân loại công việc trong kho GitHub.
 * - backend/src/GitHub/Labels/UpdateLabel.php: sửa tên, màu hoặc mô tả của nhãn GitHub đang có.
 * - backend/src/GitHub/Labels/DeleteLabel.php: xóa một nhãn khỏi kho GitHub sau khi kiểm tra quyền ghi.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Labels;

use App\Http\EndpointController;

final class LabelsController extends EndpointController
{
    public const ROUTES = [
        '/api/github/labels' => 'githubLabels',
        '/api/github/labels/create' => 'githubCreateLabel',
        '/api/github/labels/update' => 'githubUpdateLabel',
        '/api/github/labels/delete' => 'githubDeleteLabel',
    ];

    /**
     * Làm gì: Nhận yêu cầu liệt kê nhãn phân loại công việc.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng liệt kê nhãn phân loại công việc.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Labels/ListLabels.php: đọc danh sách nhãn và quyền sửa nhãn trong kho GitHub.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubLabels(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Labels\ListLabels($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    /**
     * Làm gì: Nhận yêu cầu tạo nhãn mới.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tạo nhãn mới.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Labels/CreateLabel.php: tạo nhãn mới để phân loại công việc trong kho GitHub.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCreateLabel(): array
    {
        $this->context->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\CreateLabel($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('name') ?? '',
            $this->context->request->bodyString('color') ?? '', $this->context->request->bodyString('description') ?? '')];
    }

    /**
     * Làm gì: Nhận yêu cầu sửa một nhãn đang có.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng sửa một nhãn đang có.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Labels/UpdateLabel.php: sửa tên, màu hoặc mô tả của nhãn GitHub đang có.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubUpdateLabel(): array
    {
        $this->context->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\UpdateLabel($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('original') ?? '',
            $this->context->request->bodyString('name') ?? '', $this->context->request->bodyString('color') ?? '', $this->context->request->bodyString('description') ?? '', $this->context->request->bodyBool('archived'))];
    }

    /**
     * Làm gì: Nhận yêu cầu xóa nhãn khỏi kho GitHub.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xóa nhãn khỏi kho GitHub.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Labels/DeleteLabel.php: xóa một nhãn khỏi kho GitHub sau khi kiểm tra quyền ghi.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubDeleteLabel(): array
    {
        $this->context->request->requireMethod('POST');
        return ['label' => (new \App\GitHub\Labels\DeleteLabel($this->context->githubRepositoryAccess ?? new \App\GitHub\Repository\RepositoryAccess()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('name') ?? '')];
    }
}
