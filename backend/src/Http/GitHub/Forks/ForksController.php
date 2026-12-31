<?php
/**
 * Làm gì: Nhận yêu cầu tạo bản sao kho của người khác trên GitHub và theo dõi lúc tạo xong.
 * Dùng đến:
 * - backend/src/GitHub/Forks/GetForkOptions.php: tìm các tài khoản hoặc tổ chức có thể nhận bản sao kho GitHub.
 * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
 * - backend/src/GitHub/Forks/CreateFork.php: tạo hoặc tìm lại bản sao kho GitHub của người khác để tránh tạo trùng khi thử lại.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/GitHub/Forks/GetForkStatus.php: kiểm tra kho được sao chép và nhánh mặc định đã sẵn sàng mở hay chưa.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Forks;

use App\Http\EndpointController;
use App\Http\HttpException;

final class ForksController extends EndpointController
{
    public const ROUTES = [
        '/api/github/fork-options' => 'githubForkOptions',
        '/api/github/forks/create' => 'githubCreateFork',
        '/api/github/forks/status' => 'githubForkStatus',
    ];

    /**
     * Làm gì: Nhận yêu cầu xem nơi có thể nhận bản sao kho GitHub.
     */
    public function githubForkOptions(): array
    {
        $this->context->request->requireMethod('GET');
        return (new \App\GitHub\Forks\GetForkOptions($this->context->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run($this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '');
    }

    /**
     * Làm gì: Nhận yêu cầu tạo bản sao kho GitHub của người khác.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tạo bản sao kho GitHub của người khác.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Forks/CreateFork.php: tạo hoặc tìm lại bản sao kho GitHub của người khác để tránh tạo trùng khi thử lại.
     * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubCreateFork(): array
    {
        $this->context->request->requireMethod('POST');
        return (new \App\GitHub\Forks\CreateFork($this->context->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run(
            $this->context->request->bodyString('owner') ?? '', $this->context->request->bodyString('repo') ?? '', $this->context->request->bodyString('destination') ?? '',
            $this->context->request->bodyString('name') ?? '', $this->context->request->bodyString('description') ?? '', $this->context->request->bodyBool('defaultBranchOnly'));
    }

    /**
     * Làm gì: Nhận yêu cầu xem bản sao kho GitHub đã sẵn sàng chưa.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem bản sao kho GitHub đã sẵn sàng chưa.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/GitHub/Forks/GetForkStatus.php: kiểm tra kho được sao chép và nhánh mặc định đã sẵn sàng mở hay chưa.
     * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubForkStatus(): array
    {
        $this->context->request->requireMethod('GET');
        $id = $this->context->request->query('id') ?? '';
        if (!ctype_digit($id) || strlen($id) > 15) throw new HttpException('ID fork không hợp lệ.', 400);
        return (new \App\GitHub\Forks\GetForkStatus($this->context->githubForks ?? new \App\GitHub\Forks\ForkRepository()))->run(
            $this->context->request->query('owner') ?? '', $this->context->request->query('repo') ?? '', $this->context->request->query('destination') ?? '', $this->context->request->query('name') ?? '', (int) $id);
    }
}
