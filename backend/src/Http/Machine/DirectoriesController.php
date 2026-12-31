<?php
/**
 * Làm gì: Nhận yêu cầu duyệt hoặc chọn thư mục được phép trên máy.
 * Dùng đến:
 * - backend/src/Machine/Directories/DirectoryBrowser.php: liệt kê các thư mục con được phép và nhận biết thư mục có chứa kho Git.
 * - backend/src/Machine/FolderPicker/NativeFolderPicker.php: mở hộp chọn thư mục phù hợp với Windows, macOS hoặc Linux.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
 */


declare(strict_types=1);

namespace App\Http\Machine;

use App\Machine\Directories\DirectoryBrowser;
use App\Machine\FolderPicker\NativeFolderPicker;
use App\Http\EndpointController;
use App\Http\HttpException;

final class DirectoriesController extends EndpointController
{
    public const ROUTES = [
        '/api/browse' => 'browse',
        '/api/pick-folder' => 'pickFolder',
    ];

    /**
     * Làm gì: Nhận yêu cầu duyệt thư mục trên máy.
     */
    public function browse(): array
    {
        $this->context->request->requireMethod('GET');

        return ['browse' => (new DirectoryBrowser($this->context->guard))->list($this->context->request->query('path'))];
    }

    /**
     * Làm gì: Nhận yêu cầu mở hộp chọn thư mục.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng mở hộp chọn thư mục.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Machine/FolderPicker/NativeFolderPicker.php: mở hộp chọn thư mục phù hợp với Windows, macOS hoặc Linux.
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
     */
    public function pickFolder(): array
    {
        $this->context->request->requireMethod('POST');
        // Tắt giới hạn thời gian thực thi PHP vì không thể đoán người dùng mất bao lâu để chọn thư mục.
        set_time_limit(0);
        $start = $this->context->request->bodyString('start');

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

        return ['folder' => $this->context->guard->resolve($folder)];
    }
}
