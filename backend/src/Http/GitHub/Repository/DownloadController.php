<?php
/**
 * Làm gì: Nhận yêu cầu tải kho GitHub về máy dưới dạng kho Git hoặc tệp nén.
 * Dùng đến:
 * - backend/src/GitHub/Repository/ReadGitHubRepository.php: chuyển việc xem kho, đọc tệp, tải tệp nén và tải kho về máy cho đúng phần xử lý.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
 */


declare(strict_types=1);

namespace App\Http\GitHub\Repository;

use App\GitHub\Repository\ReadGitHubRepository;
use App\Machine\Directories\DirectoryException;
use App\Machine\Directories\PathGuard;
use App\Http\EndpointController;

final class DownloadController extends EndpointController
{
    public const ROUTES = [
        '/api/github/clone' => 'githubClone',
        '/api/github/zip' => 'githubZip',
    ];

    /**
     * Làm gì: Nhận yêu cầu tải nhánh GitHub thành kho Git trên máy.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tải nhánh GitHub thành kho Git trên máy.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Repository/ReadGitHubRepository.php: chuyển việc xem kho, đọc tệp, tải tệp nén và tải kho về máy cho đúng phần xử lý.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
     */
    public function githubClone(): array
    {
        $this->context->request->requireMethod('POST');
        // Tắt giới hạn thời gian chạy PHP vì quá trình tải và clone repo lớn có thể kéo dài.
        set_time_limit(0);
        $requestedDir = $this->context->request->bodyString('targetDir');
        $targetParent = $requestedDir !== null && trim($requestedDir) !== ''
            ? $this->context->guard->resolve($requestedDir)
            : $this->resolveDownloadsDirectory();
        $reader = $this->context->githubRepoReader ?? new ReadGitHubRepository();

        return ['clone' => $reader->cloneBranch(
            $this->context->runner,
            $this->context->request->bodyString('owner') ?? '',
            $this->context->request->bodyString('repo') ?? '',
            $this->context->request->bodyString('ref'),
            $targetParent,
        )];
    }

    /**
     * Làm gì: Tìm thư mục nhận kho được tải về và giữ trong vùng được phép.
     * Cách làm:
     * 1. Thử thư mục tải xuống từ cài đặt máy, thư mục cá nhân và thư mục mặc định.
     * 2. Chọn thư mục có sẵn hoặc tạo thư mục con nếu thư mục cha được phép.
     * 3. Nếu chưa tìm được thì dùng thư mục mặc định đã được kiểm tra.
     * Dùng đến:
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
     */
    private function resolveDownloadsDirectory(): string
    {
        $candidates = [];
        $xdgDownload = getenv('XDG_DOWNLOAD_DIR');
        if (is_string($xdgDownload) && trim($xdgDownload) !== '') {
            $candidates[] = trim($xdgDownload);
        }
        $home = getenv('HOME') ?: getenv('USERPROFILE') ?: '';
        if (is_string($home) && trim($home) !== '') {
            $candidates[] = rtrim($home, '/\\') . DIRECTORY_SEPARATOR . 'Downloads';
        }
        $candidates[] = rtrim($this->context->defaultCwd, '/\\') . DIRECTORY_SEPARATOR . 'Downloads';

        foreach ($candidates as $dir) {
            // Ưu tiên dùng ngay nếu thư mục Downloads đã có sẵn và nằm trong vùng PathGuard cho phép.
            if (is_dir($dir)) {
                try {
                    return $this->context->guard->resolve($dir);
                } catch (DirectoryException) {
                    continue;
                }
            }
            // Nếu thư mục Downloads chưa tồn tại nhưng thư mục cha hợp lệ -> tự tạo mới bên trong vùng cho phép.
            $parent = dirname($dir);
            if ($parent !== '' && is_dir($parent)) {
                try {
                    $resolvedParent = $this->context->guard->resolve($parent);
                    $target = $resolvedParent . DIRECTORY_SEPARATOR . basename($dir);
                    if (!is_dir($target)) {
                        @mkdir($target, 0755, true);
                    }
                    if (is_dir($target)) {
                        return $this->context->guard->resolve($target);
                    }
                } catch (DirectoryException) {
                    continue;
                }
            }
        }

        // Phương án dự phòng cuối cùng nếu không có thư mục Downloads nào khả dụng.
        return $this->context->guard->resolve($this->context->defaultCwd);
    }

    /**
     * Làm gì: Nhận yêu cầu tải nhánh GitHub thành tệp nén ZIP.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tải nhánh GitHub thành tệp nén ZIP.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/GitHub/Repository/ReadGitHubRepository.php: chuyển việc xem kho, đọc tệp, tải tệp nén và tải kho về máy cho đúng phần xử lý.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function githubZip(): array
    {
        $this->context->request->requireMethod('GET');
        set_time_limit(0);
        $reader = $this->context->githubRepoReader ?? new ReadGitHubRepository();

        return ['__binary' => $reader->downloadZip(
            $this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '',
            $this->context->request->query('ref'),
        )];
    }
}
