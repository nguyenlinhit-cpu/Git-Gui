<?php
/**
 * Làm gì: Đọc danh sách tệp và ghép thành sơ đồ thư mục, mã nguồn cùng các liên kết giữa chúng.
 * Dùng đến:
 * - backend/src/CodeAnalysis/References/ExtractReferencesService.php: chọn cách tìm liên kết phù hợp với PHP, JavaScript, HTML hoặc CSS.
 * - backend/src/CodeAnalysis/References/LinkGlobalJsService.php: nối lời gọi giữa những tệp JavaScript cùng được một trang nạp vào.
 * - backend/src/CodeAnalysis/Sql/ParseSqlSchemaService.php: đọc tệp SQL để nhận biết bảng dữ liệu, cột và mối liên hệ giữa các bảng.
 * - backend/src/CodeAnalysis/Sql/LinkSqlQueriesService.php: nối câu lệnh đọc hoặc sửa dữ liệu trong mã nguồn với bảng dữ liệu tương ứng.
 * - backend/src/CodeAnalysis/Graph/GraphBuilder.php: tạo các điểm và đường nối của sơ đồ từ tệp, địa chỉ gọi và bảng dữ liệu.
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 * - backend/src/CodeAnalysis/References/ResolveReferenceService.php: tìm tệp trong dự án tương ứng với đường dẫn hoặc tên được gọi trong mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis;

use App\CodeAnalysis\References\ExtractReferencesService;
use App\CodeAnalysis\References\ResolveReferenceService;
use App\CodeAnalysis\References\LinkGlobalJsService;
use App\CodeAnalysis\Sql\ParseSqlSchemaService;
use App\CodeAnalysis\Sql\LinkSqlQueriesService;
use App\CodeAnalysis\Graph\GraphBuilder;
use App\CodeAnalysis\Paths\PathUtils;


final class AnalyzeCodebaseService
{
    private readonly ExtractReferencesService $extractReferences;
    private readonly LinkGlobalJsService $linkGlobalJs;
    private readonly ParseSqlSchemaService $parseSqlSchema;
    private readonly LinkSqlQueriesService $linkSqlQueries;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc danh sách tệp và ghép thành sơ đồ thư mục, mã nguồn cùng các liên kết giữa chúng.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
     * Dùng đến:
     * - backend/src/CodeAnalysis/References/ExtractReferencesService.php: chọn cách tìm liên kết phù hợp với PHP, JavaScript, HTML hoặc CSS.
     * - backend/src/CodeAnalysis/References/LinkGlobalJsService.php: nối lời gọi giữa những tệp JavaScript cùng được một trang nạp vào.
     * - backend/src/CodeAnalysis/Sql/ParseSqlSchemaService.php: đọc tệp SQL để nhận biết bảng dữ liệu, cột và mối liên hệ giữa các bảng.
     * - backend/src/CodeAnalysis/Sql/LinkSqlQueriesService.php: nối câu lệnh đọc hoặc sửa dữ liệu trong mã nguồn với bảng dữ liệu tương ứng.
     */
    public function __construct(
        ?ExtractReferencesService $extractReferences = null,
        ?LinkGlobalJsService $linkGlobalJs = null,
        ?ParseSqlSchemaService $parseSqlSchema = null,
        ?LinkSqlQueriesService $linkSqlQueries = null,
    ) {
        $this->extractReferences = $extractReferences ?? new ExtractReferencesService();
        $this->linkGlobalJs = $linkGlobalJs ?? new LinkGlobalJsService();
        $this->parseSqlSchema = $parseSqlSchema ?? new ParseSqlSchemaService();
        $this->linkSqlQueries = $linkSqlQueries ?? new LinkSqlQueriesService();
    }

    /**
     * Làm gì: Ghép danh sách tệp thành sơ đồ mã nguồn của dự án.
     * Cách làm:
     * 1. Làm sạch danh sách tệp và tạo cây thư mục cùng các điểm đại diện cho tệp.
     * 2. Tìm liên kết trong mã nguồn, lời gọi JavaScript và các bảng dữ liệu.
     * 3. Gom các đường nối, màu thư mục và thống kê để giao diện vẽ sơ đồ.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Graph/GraphBuilder.php: tạo các điểm và đường nối của sơ đồ từ tệp, địa chỉ gọi và bảng dữ liệu.
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     * - backend/src/CodeAnalysis/References/LinkGlobalJsService.php: nối lời gọi giữa những tệp JavaScript cùng được một trang nạp vào.
     * - backend/src/CodeAnalysis/Sql/ParseSqlSchemaService.php: đọc tệp SQL để nhận biết bảng dữ liệu, cột và mối liên hệ giữa các bảng.
     * - backend/src/CodeAnalysis/Sql/LinkSqlQueriesService.php: nối câu lệnh đọc hoặc sửa dữ liệu trong mã nguồn với bảng dữ liệu tương ứng.
     *
     * @param list<array<string, mixed>> $rawFiles
     * @param list<string> $extraFolders
     * @return array<string, mixed>
     */
    public function analyze(array $rawFiles, string $projectName = 'project', array $extraFolders = []): array
    {
        [$files, $rootName, $cleanedExtra] = $this->normalizeInputs($rawFiles, $projectName, $extraFolders);
        $graph = new GraphBuilder($rootName);

        // Đăng ký trước các thư mục bổ sung (ví dụ thư mục rỗng) nếu không nằm trong danh sách bị bỏ qua
        foreach ($cleanedExtra as $dir) {
            if (!PathUtils::isIgnoredPath($dir)) {
                $graph->registry->ensureFolder($dir);
            }
        }
        // Đưa từng file đã chuẩn hóa thành một nút (node) trên đồ thị
        foreach ($files as $f) {
            $graph->addFileNode($f);
        }

        // Tạo tham chiếu hàm (first-class callable) để các service con thêm cạnh và nút bảng DB trực tiếp vào đồ thị
        $addDepRef = $graph->addDepRef(...);
        $ensureDbTableNode = $graph->ensureDbTableNode(...);

        // 1. Code, API & Route dependency resolution
        $this->resolveCodeDependencies($files, $graph);

        // 2. Classic <script> JS global calls & MySQL/PostgreSQL schema + SQL queries
        $this->linkGlobalJs->link($files, $graph->edges, $graph->nodeMap, $addDepRef);
        $this->parseSqlSchema->parse($files, $graph->dbTableMap, $ensureDbTableNode, $addDepRef);
        $this->linkSqlQueries->link($files, $graph->dbTableMap, $ensureDbTableNode, $addDepRef);

        // 3. Finalize folder colors, counts, hubs & structural spine edges
        return $graph->finalize($rootName, $files);
    }

    /**
     * Làm gì: Làm sạch danh sách tệp và thư mục trước khi phân tích.
     * Cách làm:
     * 1. Thống nhất đường dẫn, bỏ tệp không cần đọc và nhận biết loại nội dung.
     * 2. Nếu mọi tệp cùng nằm trong một thư mục bọc ngoài thì bỏ lớp bọc đó.
     * 3. Gom lại tệp hợp lệ cùng các thư mục bổ sung.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     *
     * @param list<array<string, mixed>> $rawFiles
     * @param list<string> $extraFolders
     * @return array{0: list<array{path: string, content: string, size: int, isBinary: bool, lang: string}>, 1: string, 2: list<string>}
     */
    private function normalizeInputs(array $rawFiles, string $projectName, array $extraFolders): array
    {
        $files = [];
        foreach ($rawFiles as $f) {
            $p = PathUtils::normalizePath(isset($f['path']) ? (string) $f['path'] : '');
            // Bỏ qua file không có đường dẫn hoặc nằm trong thư mục bị loại trừ (.git, vendor, node_modules...)
            if ($p === '' || PathUtils::isIgnoredPath($p)) {
                continue;
            }
            // Nếu đầu vào không chỉ rõ isBinary thì đoán dựa vào phần mở rộng của tên file
            $binary = array_key_exists('isBinary', $f) && $f['isBinary'] !== null
                ? (bool) $f['isBinary']
                : PathUtils::isBinaryFile($p);
            // File nhị phân (ảnh, font, zip...) không lưu nội dung dạng chuỗi để tránh lỗi và nặng bộ nhớ
            $content = !$binary && isset($f['content']) && is_string($f['content']) ? $f['content'] : '';
            $size = array_key_exists('size', $f) && $f['size'] !== null ? (int) $f['size'] : strlen($content);
            $files[] = [
                'path' => $p,
                'content' => $content,
                'size' => $size,
                'isBinary' => $binary,
                'lang' => PathUtils::detectLanguage($p),
            ];
        }

        $cleanedExtra = [];
        foreach ($extraFolders as $d) {
            $norm = PathUtils::normalizePath((string) $d);
            if ($norm !== '') {
                $cleanedExtra[] = $norm;
            }
        }

        // Kiểm tra xem tất cả file có dùng chung một thư mục bọc ngoài duy nhất hay không (thường gặp khi kéo-thả cả folder từ trình duyệt)
        $rootName = $projectName;
        if ($files !== [] && $cleanedExtra === []) {
            $firstSeg = explode('/', $files[0]['path'], 2)[0];
            $allShareRoot = true;
            foreach ($files as $f) {
                if (!str_contains($f['path'], '/') || explode('/', $f['path'], 2)[0] !== $firstSeg) {
                    $allShareRoot = false;
                    break;
                }
            }
            // Nếu mọi file đều chung gốc, dùng tên thư mục đó làm tên dự án và bỏ tiền tố lặp lại ở từng đường dẫn file
            if ($allShareRoot) {
                $rootName = $firstSeg;
                $prefixLen = strlen($firstSeg) + 1;
                foreach ($files as $i => $f) {
                    $files[$i]['path'] = substr($f['path'], $prefixLen);
                }
            }
        }

        return [$files, $rootName, $cleanedExtra];
    }

    /**
     * Làm gì: Tìm và nối các phần mà từng tệp mã nguồn gọi đến.
     * Cách làm:
     * 1. Chọn cách đọc phù hợp với loại tệp.
     * 2. Tìm địa chỉ, đường dẫn hoặc tên phần xử lý được.
     * 3. Đối chiếu với tệp trong dự án và ghi đường nối cùng vị trí dòng nếu tìm được.
     * Dùng đến:
     * - backend/src/CodeAnalysis/References/ResolveReferenceService.php: tìm tệp trong dự án tương ứng với đường dẫn hoặc tên được gọi trong mã nguồn.
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     * - backend/src/CodeAnalysis/References/ExtractReferencesService.php: chọn cách tìm liên kết phù hợp với PHP, JavaScript, HTML hoặc CSS.
     * - backend/src/CodeAnalysis/Graph/GraphBuilder.php: tạo các điểm và đường nối của sơ đồ từ tệp, địa chỉ gọi và bảng dữ liệu.
     *
     * @param list<array{path: string, content: string, size: int, isBinary: bool, lang: string}> $files
     */
    private function resolveCodeDependencies(array $files, GraphBuilder $graph): void
    {
        $resolver = new ResolveReferenceService($files);
        foreach ($files as $f) {
            if ($f['isBinary'] || $f['content'] === '') {
                continue;
            }
            $sourceId = 'file:' . $f['path'];
            foreach ($this->extractReferences->extract($f['content'], $f['lang']) as $ref) {
                $targetId = null;
                if ($ref['kind'] === 'api') {
                    // Nếu là API nội bộ (không phải http:// hoặc https:// ra ngoài), ưu tiên nối thẳng tới file xử lý trong dự án
                    if (!PathUtils::isExternalUrl($ref['endpoint'])) {
                        // Thử tìm file định nghĩa route PHP khớp với đường dẫn API này
                        $routeHit = $resolver->resolve($f['path'], ['kind' => 'route', 'raw' => $ref['raw']]);
                        if (is_array($routeHit) && $routeHit['path'] !== $f['path']) {
                            $targetId = 'file:' . $routeHit['path'];
                            // Nếu biết tên hàm/handler xử lý route thì gắn thêm vào nhãn hiển thị (ví dụ: /api/status → status())
                            if ($routeHit['handler'] !== null && $routeHit['handler'] !== '') {
                                $baseEp = $ref['endpoint'] !== '' ? $ref['endpoint'] : $ref['raw'];
                                $ref['endpoint'] = "{$baseEp} → {$routeHit['handler']}()";
                            }
                        }
                        // Nếu không khớp route PHP, thử tìm như một file PHP/JSON cụ thể trong dự án
                        if ($targetId === null) {
                            $resolved = $resolver->resolve($f['path'], ['kind' => 'path', 'raw' => $ref['raw']]);
                            if (is_string($resolved) && $resolved !== $f['path']) {
                                $targetId = 'file:' . $resolved;
                            }
                        }
                    }
                    // Không tìm thấy file nội bộ đích (hoặc là API bên ngoài) -> tạo nút API độc lập trên đồ thị
                    if ($targetId === null) {
                        $ep = $ref['endpoint'] !== '' ? $ref['endpoint'] : $ref['raw'];
                        // Lọc bớt chuỗi rác không giống URL hay đường dẫn (không có '/' và cũng không có '.')
                        if ($ep === '' || (!PathUtils::isExternalUrl($ep) && !str_contains($ep, '/') && !str_contains($ep, '.'))) {
                            continue;
                        }
                        $targetId = $graph->ensureApiNode($ep, $ref['method']);
                    }
                } else {
                    // Tham chiếu dạng đường dẫn file hoặc tên class/namespace PHP
                    $targetPath = $resolver->resolve($f['path'], $ref);
                    if (!is_string($targetPath) || $targetPath === $f['path']) {
                        continue;
                    }
                    $targetId = 'file:' . $targetPath;
                }

                // Không tạo đường nối rỗng hoặc tự nối vào chính file nguồn
                if ($targetId === '' || $targetId === $sourceId) {
                    continue;
                }

                // Đánh dấu cờ isApi để giao diện tô màu/kiểu nét riêng cho đường gọi API và form gửi dữ liệu
                $isApi = $ref['kind'] === 'api' || $ref['edgeType'] === 'api-call' || $ref['edgeType'] === 'html-form';
                $graph->addDepRef($sourceId, $targetId, [
                    'line' => $ref['line'],
                    'raw' => $ref['raw'],
                    'edgeType' => $ref['edgeType'],
                    'method' => $ref['method'],
                    'endpoint' => $ref['endpoint'] !== '' ? $ref['endpoint'] : $ref['raw'],
                ], $isApi);
            }
        }
    }
}
