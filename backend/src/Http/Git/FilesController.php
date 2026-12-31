<?php
/**
 * Làm gì: Nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 * Dùng đến:
 * - backend/src/Git/RepositoryFiles/RestoreRepositoryFiles.php: khôi phục một tệp, nhiều tệp hoặc cả kho về bản lưu người dùng chọn.
 * - backend/src/Git/RepositoryFiles/BrowseRepositoryFiles.php: liệt kê tệp trong kho Git và đọc nội dung tệp được chọn để hiển thị.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/Git/RepositoryFiles/SaveRepositoryFile.php: lưu nội dung người dùng chỉnh sửa vào tệp hợp lệ trong kho Git đang mở.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\Git;

use App\Git\RepositoryFiles\BrowseRepositoryFiles;
use App\Git\RepositoryFiles\RestoreRepositoryFiles;
use App\Git\RepositoryFiles\SaveRepositoryFile;
use App\Http\EndpointController;
use App\Http\HttpException;

final class FilesController extends EndpointController
{
    public const ROUTES = [
        '/api/explorer' => 'explorer',
        '/api/file/save' => 'saveFile',
        '/api/restore' => 'restore',
    ];

    /**
     * Làm gì: Nhận yêu cầu xem danh sách hoặc nội dung tệp trong kho Git.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem danh sách hoặc nội dung tệp trong kho Git.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Git/RepositoryFiles/RestoreRepositoryFiles.php: khôi phục một tệp, nhiều tệp hoặc cả kho về bản lưu người dùng chọn.
     * - backend/src/Git/RepositoryFiles/BrowseRepositoryFiles.php: liệt kê tệp trong kho Git và đọc nội dung tệp được chọn để hiển thị.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function explorer(): array
    {
        $this->context->request->requireMethod('GET');

        if ($this->context->request->query('tracked') === '1') {
            return ['files' => (new RestoreRepositoryFiles($this->context->repository()))->listTrackedFiles()];
        }

        return (new BrowseRepositoryFiles($this->context->repository()))->run($this->context->request->query('file'));
    }

    /**
     * Làm gì: Nhận yêu cầu lưu tệp đã chỉnh sửa.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng lưu tệp đã chỉnh sửa.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/Git/RepositoryFiles/SaveRepositoryFile.php: lưu nội dung người dùng chỉnh sửa vào tệp hợp lệ trong kho Git đang mở.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function saveFile(): array
    {
        $this->context->request->requireMethod('POST');
        if (trim($this->context->request->cwd() ?? '') === '') {
            throw new HttpException('Cần chọn thư mục repo trước khi lưu tệp.');
        }
        $file = $this->context->request->bodyString('file');
        if ($file === null || trim($file) === '') {
            throw new HttpException('Thiếu tham số file.');
        }
        $content = $this->context->request->bodyString('content');
        if ($content === null) {
            throw new HttpException('Thiếu tham số content.');
        }

        return (new SaveRepositoryFile($this->context->repository()))->run($file, $content);
    }

    /**
     * Làm gì: Nhận yêu cầu khôi phục tệp về bản lưu được chọn.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng khôi phục tệp về bản lưu được chọn.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/Git/RepositoryFiles/RestoreRepositoryFiles.php: khôi phục một tệp, nhiều tệp hoặc cả kho về bản lưu người dùng chọn.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function restore(): array
    {
        $this->context->request->requireMethod('POST');
        // Bắt buộc người dùng chỉ định rõ cwd cho thao tác khôi phục để tránh vô tình ghi đè thư mục gốc chạy server.
        if (trim($this->context->request->cwd() ?? '') === '') {
            throw new HttpException('Cần chọn thư mục repo trước khi khôi phục.');
        }
        $scope = $this->context->request->bodyString('scope') ?? '';
        (new RestoreRepositoryFiles($this->context->repository()))->run(
            $scope,
            $this->context->request->bodyString('hash') ?? '',
            $this->context->request->bodyString('file'),
            $scope === 'files' ? $this->context->request->bodyStringList('files') : [],
        );

        return [];
    }
}
