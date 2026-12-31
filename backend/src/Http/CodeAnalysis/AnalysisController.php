<?php
/**
 * Làm gì: Nhận yêu cầu quét mã nguồn, tạo sơ đồ và tải bản sơ đồ xem ngoại tuyến.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Demo/GetDemoCodebaseService.php: cung cấp một dự án mẫu nhỏ để người dùng thử sơ đồ mã nguồn.
 * - backend/src/CodeAnalysis/AnalyzeCodebaseService.php: đọc danh sách tệp và ghép thành sơ đồ thư mục, mã nguồn cùng các liên kết giữa chúng.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/CodeAnalysis/Scan/ScanDirectoryService.php: quét tệp và thư mục của dự án, bỏ qua phần không cần đọc và giới hạn dung lượng.
 * - backend/src/CodeAnalysis/Export/BuildWebExportService.php: gộp sơ đồ, mã hiển thị và giao diện thành bản HTML xem được khi không có mạng.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
 */


declare(strict_types=1);

namespace App\Http\CodeAnalysis;

use App\CodeAnalysis\AnalyzeCodebaseService;
use App\CodeAnalysis\Export\BuildWebExportService;
use App\CodeAnalysis\Demo\GetDemoCodebaseService;
use App\CodeAnalysis\Scan\ScanDirectoryService;
use App\Http\EndpointController;
use App\Http\HttpException;
use App\Http\Request;

final class AnalysisController extends EndpointController
{
    public const ROUTES = [
        '/api/analysis/demo' => 'analysisDemo',
        '/api/analysis/scan' => 'analysisScan',
        '/api/analysis/analyze' => 'analysisAnalyze',
        '/api/analysis/export' => 'analysisExport',
    ];

    /**
     * Làm gì: Nhận yêu cầu xem sơ đồ dự án mẫu.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem sơ đồ dự án mẫu.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Demo/GetDemoCodebaseService.php: cung cấp một dự án mẫu nhỏ để người dùng thử sơ đồ mã nguồn.
     * - backend/src/CodeAnalysis/AnalyzeCodebaseService.php: đọc danh sách tệp và ghép thành sơ đồ thư mục, mã nguồn cùng các liên kết giữa chúng.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function analysisDemo(): array
    {
        $this->context->request->requireMethod('GET');
        $files = (new GetDemoCodebaseService())->getFiles();

        return ['graph' => (new AnalyzeCodebaseService())->analyze($files, 'demo-php-web')];
    }

    /**
     * Làm gì: Nhận yêu cầu quét thư mục và dựng sơ đồ mã nguồn.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng quét thư mục và dựng sơ đồ mã nguồn.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/CodeAnalysis/Scan/ScanDirectoryService.php: quét tệp và thư mục của dự án, bỏ qua phần không cần đọc và giới hạn dung lượng.
     * - backend/src/CodeAnalysis/AnalyzeCodebaseService.php: đọc danh sách tệp và ghép thành sơ đồ thư mục, mã nguồn cùng các liên kết giữa chúng.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     * - backend/src/Machine/Directories/PathGuard.php: giới hạn các thư mục mà ứng dụng được phép đọc hoặc thay đổi.
     */
    public function analysisScan(): array
    {
        $this->context->request->requireMethod('GET');
        $dir = $this->context->request->query('dir') ?? $this->context->request->query('cwd');
        if ($dir === null) {
            throw new HttpException('Thiếu tham số dir.', 400);
        }

        $resolved = $this->context->guard->resolve($dir);
        $scanned = (new ScanDirectoryService())->scan($resolved);
        $graph = (new AnalyzeCodebaseService())->analyze(
            $scanned['files'],
            $scanned['projectName'],
            $scanned['folders'],
        );

        return [
            'projectName' => $scanned['projectName'],
            'rootDir' => $scanned['rootDir'],
            'extraFolders' => $scanned['folders'],
            'truncated' => $scanned['truncated'],
            'graph' => $graph,
        ];
    }

    /**
     * Làm gì: Nhận yêu cầu dựng sơ đồ từ các tệp được gửi lên.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng dựng sơ đồ từ các tệp được gửi lên.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/CodeAnalysis/AnalyzeCodebaseService.php: đọc danh sách tệp và ghép thành sơ đồ thư mục, mã nguồn cùng các liên kết giữa chúng.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function analysisAnalyze(): array
    {
        $this->context->request->requireMethod('POST');
        [$files, $projectName, $extraFolders] = $this->analysisPayload();

        return ['graph' => (new AnalyzeCodebaseService())->analyze($files, $projectName, $extraFolders)];
    }

    /**
     * Làm gì: Nhận yêu cầu tạo bản sơ đồ xem ngoại tuyến.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tạo bản sơ đồ xem ngoại tuyến.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/CodeAnalysis/AnalyzeCodebaseService.php: đọc danh sách tệp và ghép thành sơ đồ thư mục, mã nguồn cùng các liên kết giữa chúng.
     * - backend/src/CodeAnalysis/Export/BuildWebExportService.php: gộp sơ đồ, mã hiển thị và giao diện thành bản HTML xem được khi không có mạng.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function analysisExport(): array
    {
        $this->context->request->requireMethod('POST');
        [$files, $projectName, $extraFolders] = $this->analysisPayload();
        $graph = (new AnalyzeCodebaseService())->analyze($files, $projectName, $extraFolders);

        return (new BuildWebExportService())->build($graph);
    }

    /**
     * Làm gì: Đọc danh sách tệp và tên dự án để dựng sơ đồ mã nguồn.
     * Cách làm:
     * 1. Đọc dữ liệu gửi lên trong giới hạn dành cho phân tích mã nguồn.
     * 2. Bắt buộc có danh sách tệp, lấy tên dự án và giữ những thư mục bổ sung hợp lệ.
     * Dùng đến:
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     */
    private function analysisPayload(): array
    {
        $body = $this->context->request->json(Request::MAX_ANALYSIS_BODY);
        if (!isset($body['files']) || !is_array($body['files']) || !array_is_list($body['files'])) {
            throw new HttpException('Thiếu danh sách files hợp lệ.', 400);
        }

        $projectName = isset($body['projectName']) && is_string($body['projectName']) && $body['projectName'] !== ''
            ? $body['projectName']
            : 'project';
        $extraFolders = [];
        if (isset($body['extraFolders']) && is_array($body['extraFolders'])) {
            foreach ($body['extraFolders'] as $folder) {
                if (is_string($folder)) {
                    $extraFolders[] = $folder;
                }
            }
        }

        return [$body['files'], $projectName, $extraFolders];
    }
}
