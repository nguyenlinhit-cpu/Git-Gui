<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "nhạc trưởng" (trung tâm điều phối) cho toàn bộ tính năng phân
 * tích cấu trúc mã nguồn (Codebase Constellation) của ứng dụng Git GUI.
 * Giống như người vẽ bản đồ thành phố: nó nhận danh sách tất cả các file trong
 * một dự án, rồi nhờ các bộ phận chuyên môn đọc từng file để tìm xem file nào
 * gọi tới file nào, gọi API nào, hay đọc/ghi bảng cơ sở dữ liệu nào, sau đó
 * ghép tất cả thành một dữ liệu đồ thị (graph) hoàn chỉnh sẵn sàng xuất JSON
 * gửi lên giao diện vẽ chòm sao (constellation).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: Các API endpoint / Controller phụ trách phân tích codebase
 *   (khi người dùng mở tab phân tích dự án hoặc chạy bản demo).
 * - Gọi tới:
 *   + PathUtils: Chuẩn hóa đường dẫn, bỏ qua thư mục rác, nhận diện ngôn ngữ/nhị phân.
 *   + GraphBuilder: Tạo nút file, nút API, nút bảng DB, nối cạnh phụ thuộc và tổng kết thống kê.
 *   + ExtractReferencesService: Quét nội dung code để trích xuất các lời gọi/import/form/API.
 *   + ResolveReferenceService: Tra cứu xem mỗi đường dẫn/class/route trỏ về file thật nào trong dự án.
 *   + LinkGlobalJsService: Nối các lời gọi hàm JS toàn cục giữa nhiều file <script> chung một trang.
 *   + ParseSqlSchemaService: Đọc file .sql để dựng các nút bảng/view và quan hệ khóa ngoại (FK).
 *   + LinkSqlQueriesService: Tìm các câu truy vấn SQL trong PHP/JS để nối tới bảng cơ sở dữ liệu.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Làm sạch và chuẩn hóa danh sách file + thư mục đầu vào (normalizeInputs).
 * Bước 2: Khởi tạo GraphBuilder, tạo sẵn các thư mục bổ sung và thêm toàn bộ nút file.
 * Bước 3: Phân tích phụ thuộc code/API/route giữa các file (resolveCodeDependencies).
 * Bước 4: Chạy các bộ phân tích chuyên sâu: gọi hàm JS toàn cục, cấu trúc bảng SQL, câu truy vấn SQL.
 * Bước 5: Nhờ GraphBuilder gán màu thư mục, đếm số liệu thống kê và trả về mảng kết quả đồ thị.
 * ============================================================================
 */

namespace App\CodeAnalysis;

use App\CodeAnalysis\References\ExtractReferencesService;
use App\CodeAnalysis\References\ResolveReferenceService;
use App\CodeAnalysis\References\LinkGlobalJsService;
use App\CodeAnalysis\Sql\ParseSqlSchemaService;
use App\CodeAnalysis\Sql\LinkSqlQueriesService;
use App\CodeAnalysis\Graph\GraphBuilder;
use App\CodeAnalysis\Paths\PathUtils;

// Orchestrates full codebase analysis into a JSON-serializable hierarchical cluster graph.
final class AnalyzeCodebaseService
{
    private readonly ExtractReferencesService $extractReferences;
    private readonly LinkGlobalJsService $linkGlobalJs;
    private readonly ParseSqlSchemaService $parseSqlSchema;
    private readonly LinkSqlQueriesService $linkSqlQueries;

    /**
     * Chức năng: Khởi tạo dịch vụ điều phối phân tích mã nguồn cùng 4 dịch vụ con chuyên trách.
     * Đầu vào / Đầu ra:
     * - Nhận tùy chọn 4 dịch vụ con (có thể truyền vào để test/tùy biến, hoặc để null để tự tạo mặc định).
     * - Không trả về giá trị (hàm khởi tạo đối tượng).
     * Gọi đến đâu: Khởi tạo mới ExtractReferencesService, LinkGlobalJsService, ParseSqlSchemaService, LinkSqlQueriesService nếu chưa được truyền vào.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra từng tham số dịch vụ; nếu null thì dùng toán tử `??` tạo mới đối tượng mặc định.
     * - Bước 2: Gán vào các thuộc tính readonly để dùng xuyên suốt quá trình phân tích.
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
     * Chức năng: Thực hiện toàn bộ quy trình phân tích một dự án thành đồ thị phân cấp (thư mục, file, API, bảng DB và các đường nối liên kết).
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $rawFiles: Mảng danh sách file thô (mỗi phần tử chứa đường dẫn path, nội dung content, kích thước size, cờ nhị phân isBinary).
     *   + $projectName: Tên dự án mặc định (mặc định là 'project').
     *   + $extraFolders: Danh sách đường dẫn các thư mục bổ sung (kể cả thư mục rỗng cần hiển thị).
     * - Đầu ra: Mảng kết quả đồ thị hoàn chỉnh (chứa folders, nodes, edges, normalizedFiles, stats) sẵn sàng chuyển sang JSON.
     * Gọi đến đâu:
     * - $this->normalizeInputs(), new GraphBuilder(), PathUtils::isIgnoredPath(),
     * - $graph->registry->ensureFolder(), $graph->addFileNode(), $graph->addDepRef(), $graph->ensureDbTableNode(),
     * - $this->resolveCodeDependencies(), $this->linkGlobalJs->link(), $this->parseSqlSchema->parse(),
     * - $this->linkSqlQueries->link(), $graph->finalize().
     * Cách hoạt động:
     * - Bước 1: Gọi normalizeInputs() để lọc file rác, chuẩn hóa đường dẫn và xác định tên thư mục gốc thực sự.
     * - Bước 2: Tạo GraphBuilder, đăng ký các thư mục phụ hợp lệ và đưa toàn bộ file vào đồ thị.
     * - Bước 3: Tạo 2 hàm callback ngắn ($addDepRef, $ensureDbTableNode) để truyền cho các dịch vụ con ghi dữ liệu vào đồ thị.
     * - Bước 4: Gọi resolveCodeDependencies() để nối liên kết import/include/use/API/route giữa các file code.
     * - Bước 5: Chạy lần lượt 3 dịch vụ phân tích bổ sung: JS toàn cục, schema bảng SQL và truy vấn SQL.
     * - Bước 6: Gọi $graph->finalize() để tô màu cụm thư mục, tạo cạnh cấu trúc cây và tổng hợp số liệu thống kê.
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
     * Chức năng: Làm sạch dữ liệu đầu vào: chuẩn hóa đường dẫn, loại bỏ file thuộc thư mục rác (như node_modules, .git), nhận diện file nhị phân/ngôn ngữ, và tự động bóc lớp thư mục bọc ngoài cùng nếu tất cả file cùng nằm chung một thư mục gốc.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $rawFiles (danh sách file thô), $projectName (tên dự án), $extraFolders (danh sách thư mục bổ sung).
     * - Đầu ra: Mảng 3 phần tử gồm: [0] danh sách file đã chuẩn hóa, [1] tên gốc dự án ($rootName), [2] danh sách thư mục bổ sung đã làm sạch.
     * Gọi đến đâu: PathUtils::normalizePath(), PathUtils::isIgnoredPath(), PathUtils::isBinaryFile(), PathUtils::detectLanguage().
     * Cách hoạt động:
     * - Bước 1: Duyệt từng file thô, chuẩn hóa đường dẫn thành dạng dấu `/`; bỏ qua nếu đường dẫn rỗng hoặc thuộc thư mục bỏ qua.
     * - Bước 2: Xác định cờ nhị phân (ưu tiên cờ có sẵn, nếu không thì đoán theo đuôi file), lấy nội dung text (để rỗng nếu là file nhị phân), tính kích thước byte và nhận diện ngôn ngữ lập trình.
     * - Bước 3: Chuẩn hóa danh sách thư mục bổ sung $extraFolders và bỏ các chuỗi rỗng.
     * - Bước 4: Nếu không có thư mục bổ sung và mọi file đều có chung thư mục cấp 1 (ví dụ người dùng chọn tải cả thư mục `my-app/...`), lấy tên đó làm $rootName và cắt bỏ tiền tố chung để cây thư mục gọn gàng hơn.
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
     * Chức năng: Đọc từng file mã nguồn (PHP, JS, HTML, CSS), trích xuất các tham chiếu (import, require, use, gọi API, form, chuyển hướng) rồi tìm đích đến tương ứng để nối các cạnh phụ thuộc vào đồ thị.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $files (danh sách file đã chuẩn hóa), $graph (đối tượng GraphBuilder đang xây dựng).
     * - Đầu ra: Không trả về giá trị; ghi trực tiếp các nút API mới (nếu có) và các cạnh phụ thuộc vào $graph.
     * Gọi đến đâu:
     * - new ResolveReferenceService(), $this->extractReferences->extract(),
     * - PathUtils::isExternalUrl(), $resolver->resolve(), $graph->ensureApiNode(), $graph->addDepRef().
     * Cách hoạt động:
     * - Bước 1: Tạo bộ tra cứu ResolveReferenceService từ toàn bộ danh sách file để lập chỉ mục đường dẫn, class PHP và route API.
     * - Bước 2: Duyệt từng file (bỏ qua file nhị phân hoặc file rỗng) và gọi ExtractReferencesService::extract() để lấy mọi tham chiếu trong file đó.
     * - Bước 3: Với mỗi tham chiếu:
     *   + Nếu là loại 'api': với đường dẫn nội bộ, thử khớp trước với route PHP (ví dụ `/api/status` -> controller), nếu không thấy thì thử khớp như đường dẫn file bình thường (ví dụ `/api/status.php`). Nếu vẫn không khớp file nào (hoặc là URL ngoài như GitHub/Slack), tạo một nút API riêng qua $graph->ensureApiNode().
     *   + Nếu là loại khác ('path' hoặc 'symbol'): nhờ $resolver->resolve() tìm đường dẫn file đích trong dự án.
     * - Bước 4: Bỏ qua trường hợp file tự trỏ vào chính mình, rồi gọi $graph->addDepRef() để thêm đường nối kèm số dòng, phương thức HTTP và nhãn endpoint.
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
