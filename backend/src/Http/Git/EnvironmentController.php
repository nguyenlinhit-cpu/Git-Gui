<?php
/**
 * Làm gì: Nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 * Dùng đến:
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/Git/Setup/InitializeRepository.php: tạo kho Git tại thư mục người dùng chọn và có thể chọn sẵn toàn bộ tệp.
 * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
 * - backend/src/Machine/Directories/DirectoryException.php: giữ thông báo lỗi khi không thể truy cập thư mục được chọn.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
 */


declare(strict_types=1);

namespace App\Http\Git;

use App\Git\Identity\ConfigureGitIdentity;
use App\Git\Setup\InitializeRepository;
use App\Machine\Directories\DirectoryException;
use App\Http\EndpointController;
use App\Http\HttpException;

final class EnvironmentController extends EndpointController
{
    public const ROUTES = [
        '/api/check' => 'check',
        '/api/init' => 'init',
        '/api/identity' => 'identity',
    ];

    /**
     * Làm gì: Nhận yêu cầu kiểm tra Git và thư mục đang mở.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng kiểm tra Git và thư mục đang mở.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/Machine/Directories/DirectoryException.php: giữ thông báo lỗi khi không thể truy cập thư mục được chọn.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
     */
    public function check(): array
    {
        $this->context->request->requireMethod('GET');
        $info = [
            'gitPath' => $this->context->locator->locate(),
            'version' => $this->context->locator->version(),
            'allowedRoots' => $this->context->guard->roots(),
        ];

        try {
            $cwd = $this->context->directory();
        } catch (DirectoryException $ex) {
            // Git vẫn dùng được, chỉ thư mục được chọn là không hợp lệ nên đính kèm $info vào lỗi trả về.
            throw new HttpException($ex->getMessage(), 400, $info);
        }

        return ['cwd' => $cwd, 'isRepository' => $this->context->runner->isRepository($cwd)] + $info;
    }

    /**
     * Làm gì: Nhận yêu cầu tạo kho Git mới.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tạo kho Git mới.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Git/Setup/InitializeRepository.php: tạo kho Git tại thư mục người dùng chọn và có thể chọn sẵn toàn bộ tệp.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function init(): array
    {
        $this->context->request->requireMethod('POST');
        $dir = $this->context->directory();
        $branch = $this->context->request->bodyString('initialBranch') ?? 'main';
        $command = new InitializeRepository($this->context->runner);

        if (!$this->context->request->bodyBool('addAll')) {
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
     * Làm gì: Nhận yêu cầu đọc hoặc lưu tên và email người tạo bản lưu.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng đọc hoặc lưu tên và email người tạo bản lưu.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
     */
    public function identity(): array
    {
        $this->context->request->requireMethod('GET', 'POST');
        $identity = new ConfigureGitIdentity($this->context->runner);

        if ($this->context->request->method() === 'POST') {
            return ['identity' => $identity->setGlobal(
                $this->context->request->bodyString('name') ?? '',
                $this->context->request->bodyString('email') ?? '',
            )];
        }

        $cwd = $this->context->request->query('cwd');

        return ['identity' => $identity->get($cwd === null ? null : $this->context->guard->resolve($cwd))];
    }
}
