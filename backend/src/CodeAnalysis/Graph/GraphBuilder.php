<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "xưởng lắp ráp đồ thị" (GraphBuilder) — nơi lưu trữ và xây dựng
 * dần mọi thành phần của bản đồ mã nguồn trong suốt quá trình phân tích:
 *   - Các nút (nodes): File mã nguồn, thư mục, endpoint API (nội bộ & bên ngoài),
 *     và bảng/view cơ sở dữ liệu.
 *   - Các cạnh nối (edges): Đường gọi phụ thuộc (import, API, SQL, khóa ngoại FK),
 *     đường cấu trúc cha-con giữa thư mục với thư mục, và giữa thư mục với file.
 *   - Số liệu thống kê: Số lượng file theo từng ngôn ngữ, số bậc vào/ra (`inDegree`,
 *     `outDegree`) của mỗi nút, tổng số bảng DB, khóa ngoại và lời gọi API.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `AnalyzeCodebaseService::analyze()` và các dịch vụ con nhận
 *   callback `addDepRef` / `ensureDbTableNode` (`LinkGlobalJsService`,
 *   `ParseSqlSchemaService`, `LinkSqlQueriesService`).
 * - Gọi tới:
 *   + `FolderRegistry`: Quản lý cây thư mục, gán màu và cộng dồn số file.
 *   + `PathUtils`: Tách tên thư mục/file và kiểm tra URL ngoài.
 *   + `SqlParserUtils::cleanSqlIdent()`: Làm sạch tên bảng cơ sở dữ liệu.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Khởi tạo cùng một `FolderRegistry` cho thư mục gốc.
 * Bước 2: Nhận thêm từng nút file (`addFileNode`), nút API (`ensureApiNode`),
 *         nút bảng DB (`ensureDbTableNode`) và nối các cạnh phụ thuộc (`addDepRef`).
 * Bước 3: Khi phân tích xong, `finalize()` đồng bộ dữ liệu DB, tô màu thư mục,
 *         tạo thêm nút & cạnh cấu trúc cho thư mục, tính toàn bộ bảng thống kê
 *         và trả về mảng JSON hoàn chỉnh.
 * ============================================================================
 */

namespace App\CodeAnalysis\Graph;

use App\CodeAnalysis\Sql\SqlParserUtils;
use App\CodeAnalysis\Paths\PathUtils;

// Mutable graph builder managing file/API/DB/folder nodes, dependency edges, and final stats.
final class GraphBuilder
{
    public readonly FolderRegistry $registry;

    /** @var array<string, array<string, mixed>> */
    public array $nodeMap = [];

    /** @var list<array<string, mixed>> */
    public array $edges = [];

    /** @var array<string, array<string, mixed>> */
    public array $dbTableMap = [];

    /** @var array<string, int> */
    private array $depEdgeIndex = [];

    private int $apiNodeCount = 0;

    /**
     * Chức năng: Khởi tạo đối tượng xây dựng đồ thị mới gắn với tên thư mục gốc của dự án.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $rootName (tên dự án / thư mục gốc).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo đối tượng).
     * Gọi đến đâu: `new FolderRegistry($rootName)`.
     * Cách hoạt động:
     * - Bước 1: Tạo sổ quản lý thư mục `FolderRegistry` làm khung chứa cho toàn bộ các nút sẽ được thêm vào sau đó.
     */
    public function __construct(string $rootName)
    {
        $this->registry = new FolderRegistry($rootName);
    }

    /**
     * Chức năng: Thêm một file mã nguồn đã chuẩn hóa thành một nút (`kind = 'file'`) trên đồ thị và gắn nó vào đúng thư mục chứa nó.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $f (mảng thông tin file gồm `path`, `content`, `size`, `isBinary`, `lang`).
     * - Đầu ra: Không trả về giá trị; cập nhật `$this->nodeMap` và đăng ký file vào `$this->registry`.
     * Gọi đến đâu: $this->registry->ensureFolder(), PathUtils::dirname(), PathUtils::basename(), $this->registry->getDepth(), $this->registry->addDirectFile().
     * Cách hoạt động:
     * - Bước 1: Đảm bảo thư mục cha của file đã tồn tại trong `FolderRegistry`.
     * - Bước 2: Tạo nút file với ID dạng `'file:' . $path`, đếm số dòng code (`substr_count("\n") + 1`), đặt sẵn `inDegree = 0` và `outDegree = 0`.
     * - Bước 3: Ghi nhận file vào danh sách con trực tiếp của thư mục cha.
     *
     * @param array{path: string, content: string, size: int, isBinary: bool, lang: string} $f
     */
    public function addFileNode(array $f): void
    {
        $folderId = $this->registry->ensureFolder(PathUtils::dirname($f['path']));
        $fileId = 'file:' . $f['path'];
        $this->nodeMap[$fileId] = [
            'id' => $fileId,
            'kind' => 'file',
            'name' => PathUtils::basename($f['path']),
            'path' => $f['path'],
            'lang' => $f['lang'],
            'folderId' => $folderId,
            'depth' => $this->registry->getDepth($folderId) + 1,
            'size' => $f['size'],
            'isBinary' => $f['isBinary'],
            'content' => $f['content'],
            'lines' => $f['content'] !== '' ? substr_count($f['content'], "\n") + 1 : 0,
            'inDegree' => 0,
            'outDegree' => 0,
        ];
        $this->registry->addDirectFile($folderId, $fileId);
    }

    /**
     * Chức năng: Thêm một tham chiếu phụ thuộc (đường nối có hướng) từ nút nguồn sang nút đích; nếu cặp nguồn-đích đã có cạnh nối thì gộp thêm chi tiết dòng gọi vào cạnh đó thay vì vẽ chồng nhiều cạnh.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $sourceId: ID nút nguồn (ví dụ `file:app.php` hoặc `db:orders`).
     *   + $targetId: ID nút đích (ví dụ `file:router.php`, `api:...`, `db:users`).
     *   + $refObj: Thông tin chi tiết lần gọi (số dòng `line`, chuỗi thô `raw`, loại cạnh `edgeType`, `method`, `endpoint`).
     *   + $isApi: Đánh dấu cạnh này có phải lời gọi API/Form hay không (mặc định `false`).
     * - Đầu ra: Không trả về giá trị; cập nhật `$this->edges`, `$this->depEdgeIndex`, và tăng `outDegree`/`inDegree` cho hai nút đầu mút.
     * Gọi đến đâu: Chỉ thao tác trên mảng nội bộ `$this->edges`, `$this->depEdgeIndex`, `$this->nodeMap`.
     * Cách hoạt động:
     * - Bước 1: Tạo khóa cặp hướng `"{$sourceId}->{$targetId}"`.
     * - Bước 2: Nếu cặp này chưa có cạnh nối -> tạo cạnh mới trong `$this->edges`, lưu chỉ số vào `$this->depEdgeIndex`, đồng thời tăng `outDegree` của nút nguồn và `inDegree` của nút đích lên 1.
     * - Bước 3: Nếu cạnh đã tồn tại và lần thêm mới là gọi API (`$isApi === true`), nâng cấp cạnh đó lên loại `'api-call'` để nổi bật trên sơ đồ.
     * - Bước 4: Kiểm tra tránh ghi trùng cùng một dòng + chuỗi gọi + phương thức vào mảng `refs`, nếu chưa có thì thêm `$refObj` vào `refs`.
     *
     * @param array<string, mixed> $refObj
     */
    public function addDepRef(string $sourceId, string $targetId, array $refObj, bool $isApi = false): void
    {
        $key = "{$sourceId}->{$targetId}";
        if (!isset($this->depEdgeIndex[$key])) {
            $this->depEdgeIndex[$key] = count($this->edges);
            $this->edges[] = [
                'source' => $sourceId,
                'target' => $targetId,
                'kind' => 'dependency',
                'edgeType' => $refObj['edgeType'],
                'isApi' => $isApi,
                'refs' => [],
            ];
            // Cập nhật số liên kết đi ra của nút nguồn và số liên kết đi vào của nút đích
            if (isset($this->nodeMap[$sourceId])) {
                $this->nodeMap[$sourceId]['outDegree']++;
            }
            if (isset($this->nodeMap[$targetId])) {
                $this->nodeMap[$targetId]['inDegree']++;
            }
        } elseif ($isApi) {
            // Nếu giữa 2 file có cả import thường lẫn gọi API, ưu tiên hiển thị cạnh dạng API
            $idx = $this->depEdgeIndex[$key];
            $this->edges[$idx]['isApi'] = true;
            $this->edges[$idx]['edgeType'] = 'api-call';
        }

        // Bỏ qua nếu chi tiết dòng gọi này đã tồn tại trên cạnh (tránh lặp trong bảng Inspector)
        $idx = $this->depEdgeIndex[$key];
        foreach ($this->edges[$idx]['refs'] as $existing) {
            if ($existing['line'] === $refObj['line'] && $existing['raw'] === $refObj['raw'] && $existing['method'] === $refObj['method']) {
                return;
            }
        }
        $this->edges[$idx]['refs'][] = $refObj;
    }

    /**
     * Chức năng: Tạo mới (hoặc cập nhật nếu đã có) một nút đại diện cho API endpoint (có thể là API ngoài như `api.github.com` hoặc route nội bộ chưa khớp file) và gom nó vào thư mục ảo `external_api/<host>` hoặc `api_endpoints`.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $endpoint (chuỗi URL/đường dẫn API), $method (phương thức HTTP như `GET`/`POST`, có thể null).
     * - Đầu ra: Chuỗi ID của nút API vừa tạo hoặc đã tồn tại (`'api:...'`).
     * Gọi đến đâu: self::parseApiEndpointLabel(), $this->registry->ensureFolder(), $this->registry->getDepth(), $this->registry->addDirectFile().
     * Cách hoạt động:
     * - Bước 1: Gọi `parseApiEndpointLabel()` để tách tên miền `$host`, nhãn hiển thị ngắn `$label` và cờ `$isExternal`.
     * - Bước 2: Sinh ID duy nhất dạng `api:<host>:<label>` (nếu API ngoài) hoặc `api:route:<label>` (nếu route nội bộ).
     * - Bước 3: Nếu nút API này đã tồn tại -> bổ sung thêm phương thức HTTP và chuỗi endpoint chưa có rồi trả về ID.
     * - Bước 4: Nếu chưa tồn tại -> tạo thư mục ảo phù hợp, tạo nút `kind = 'api'`, tăng bộ đếm `$this->apiNodeCount`, gắn vào thư mục ảo và trả về ID.
     */
    public function ensureApiNode(string $endpoint, ?string $method): string
    {
        $cleanEp = trim($endpoint);
        [$host, $label, $isExternal] = self::parseApiEndpointLabel($cleanEp);
        $apiId = 'api:' . ($isExternal ? "{$host}:{$label}" : "route:{$label}");

        // Nếu nút API đã có sẵn (ví dụ được nhiều file gọi hoặc gọi bằng cả GET lẫn POST), chỉ bổ sung metadata
        if (isset($this->nodeMap[$apiId])) {
            if ($method !== null && $method !== '' && !in_array($method, $this->nodeMap[$apiId]['methods'], true)) {
                $this->nodeMap[$apiId]['methods'][] = $method;
            }
            if (!in_array($cleanEp, $this->nodeMap[$apiId]['endpoints'], true)) {
                $this->nodeMap[$apiId]['endpoints'][] = $cleanEp;
            }
            return $apiId;
        }

        // Gom các API bên ngoài theo từng tên miền (host) và API nội bộ vào cụm api_endpoints
        $folderId = $this->registry->ensureFolder($isExternal ? "external_api/{$host}" : 'api_endpoints');
        $this->nodeMap[$apiId] = [
            'id' => $apiId,
            'kind' => 'api',
            'name' => $label,
            'path' => $cleanEp,
            'host' => $host,
            'isExternal' => $isExternal,
            'methods' => ($method !== null && $method !== '') ? [$method] : [],
            'endpoints' => [$cleanEp],
            'lang' => 'api',
            'folderId' => $folderId,
            'depth' => $this->registry->getDepth($folderId) + 1,
            'size' => 0,
            'isBinary' => false,
            'content' => '',
            'lines' => 0,
            'inDegree' => 0,
            'outDegree' => 0,
        ];
        $this->apiNodeCount++;
        $this->registry->addDirectFile($folderId, $apiId);
        return $apiId;
    }

    /**
     * Chức năng: Tạo mới (hoặc cập nhật thông tin nếu đã có) một nút đại diện cho bảng hoặc View trong cơ sở dữ liệu và đặt nó vào thư mục ảo `database`.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $rawName: Tên bảng thô (có thể kèm schema hoặc dấu ngoặc như `` `public`.`users` ``).
     *   + $opts: Tùy chọn bổ sung như `dialect` (`MySQL`/`PostgreSQL`/`SQL`), `dbKind` (`TABLE`/`VIEW`), `sqlFile` (đường dẫn file .sql định nghĩa bảng).
     * - Đầu ra: Khóa chữ thường của bảng trong `$this->dbTableMap` (ví dụ `'users'`), hoặc `null` nếu tên bảng không hợp lệ.
     * Gọi đến đâu: SqlParserUtils::cleanSqlIdent(), $this->registry->ensureFolder(), $this->registry->getDepth(), $this->registry->addDirectFile().
     * Cách hoạt động:
     * - Bước 1: Làm sạch tên bảng bằng `SqlParserUtils::cleanSqlIdent()`; nếu rỗng thì trả về `null`.
     * - Bước 2: Chuyển tên về chữ thường làm khóa tra cứu `$key`. Nếu bảng đã tồn tại trong `$this->dbTableMap`, cập nhật bổ sung `dialect`, `dbKind` (nếu là VIEW), danh sách `sqlFiles` rồi trả về `$key`.
     * - Bước 3: Nếu chưa tồn tại, tạo thư mục ảo `'database'`, tạo nút `kind = 'db'` với danh sách cột/khóa chính/khóa ngoại rỗng ban đầu, lưu vào cả `$this->dbTableMap` lẫn `$this->nodeMap`, gắn vào thư mục và trả về `$key`.
     *
     * @param array<string, mixed> $opts
     */
    public function ensureDbTableNode(string $rawName, array $opts = []): ?string
    {
        $cleanName = SqlParserUtils::cleanSqlIdent($rawName);
        if ($cleanName === '') {
            return null;
        }
        $key = strtolower($cleanName);
        if (isset($this->dbTableMap[$key])) {
            // Cập nhật thông tin chi tiết hơn (ví dụ từ 'SQL' chung chung sang 'PostgreSQL' hoặc 'MySQL')
            if (!empty($opts['dialect']) && $this->dbTableMap[$key]['dialect'] === 'SQL') {
                $this->dbTableMap[$key]['dialect'] = (string) $opts['dialect'];
            }
            if (($opts['dbKind'] ?? '') === 'VIEW') {
                $this->dbTableMap[$key]['dbKind'] = 'VIEW';
            }
            if (!empty($opts['sqlFile']) && !in_array($opts['sqlFile'], $this->dbTableMap[$key]['sqlFiles'], true)) {
                $this->dbTableMap[$key]['sqlFiles'][] = (string) $opts['sqlFile'];
            }
            return $key;
        }

        $folderId = $this->registry->ensureFolder('database');
        $dbId = 'db:' . $key;
        $dbNode = [
            'id' => $dbId,
            'kind' => 'db',
            'name' => $cleanName,
            'path' => "database/{$cleanName}",
            'tableName' => $cleanName,
            'dbKind' => (string) ($opts['dbKind'] ?? 'TABLE'),
            'dialect' => (string) ($opts['dialect'] ?? 'SQL'),
            'columns' => [],
            'primaryKeys' => [],
            'foreignKeys' => [],
            'sqlFiles' => !empty($opts['sqlFile']) ? [(string) $opts['sqlFile']] : [],
            'lang' => 'db',
            'folderId' => $folderId,
            'depth' => $this->registry->getDepth($folderId) + 1,
            'size' => 0,
            'isBinary' => false,
            'content' => '',
            'lines' => 0,
            'inDegree' => 0,
            'outDegree' => 0,
        ];
        $this->dbTableMap[$key] = $dbNode;
        $this->nodeMap[$dbId] = $dbNode;
        $this->registry->addDirectFile($folderId, $dbId);
        return $key;
    }

    /**
     * Chức năng: Hoàn tất việc dựng đồ thị sau khi tất cả các bộ phân tích đã chạy xong: đồng bộ thông tin cột/khóa của bảng DB, tô màu cụm thư mục, thêm nút và cạnh cấu trúc cây thư mục, rồi tổng hợp toàn bộ số liệu thống kê.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $rootName (tên dự án), $files (danh sách file đã chuẩn hóa).
     * - Đầu ra: Mảng kết quả đồ thị hoàn chỉnh gồm `projectName`, `rootFolderId`, `folders`, `nodes`, `edges`, `normalizedFiles` và `stats`.
     * Gọi đến đâu: $this->registry->assignColors(), $this->registry->aggregate(), $this->registry->all().
     * Cách hoạt động:
     * - Bước 1: Đồng bộ ngược các thay đổi cột/khóa chính/khóa ngoại từ `$this->dbTableMap` vào `$this->nodeMap` (vì mảng PHP được sao chép theo giá trị) trong khi vẫn giữ nguyên `inDegree` và `outDegree` đã đếm được trên `$this->nodeMap`.
     * - Bước 2: Gọi `assignColors()` và `aggregate()` để tô màu và đếm tổng file cho toàn bộ cây thư mục.
     * - Bước 3: Biến mỗi thư mục thành một nút `kind = 'folder'` trong `$this->nodeMap` và tạo các cạnh cấu trúc (`hierarchy` giữa thư mục cha-con, `contain` giữa thư mục và các nút con trực tiếp).
     * - Bước 4: Đếm số file theo từng ngôn ngữ (`langCounts`), tổng số cạnh phụ thuộc, tổng số lời gọi API và tổng số khóa ngoại (`db-fk`).
     * - Bước 5: Đóng gói tất cả thành mảng kết quả trả về cho API.
     *
     * @param list<array{path: string, content: string, size: int, isBinary: bool, lang: string}> $files
     * @return array<string, mixed>
     */
    public function finalize(string $rootName, array $files): array
    {
        // Đồng bộ lại các nút bảng DB (đã được ParseSqlSchemaService điền thêm columns/PK/FK) sang nodeMap
        foreach ($this->dbTableMap as $dbNode) {
            $id = (string) $dbNode['id'];
            if (isset($this->nodeMap[$id])) {
                $dbNode['inDegree'] = $this->nodeMap[$id]['inDegree'];
                $dbNode['outDegree'] = $this->nodeMap[$id]['outDegree'];
                $this->nodeMap[$id] = $dbNode;
            }
        }

        $this->registry->assignColors();
        $this->registry->aggregate();
        $folders = $this->registry->all();

        // Tạo nút trung tâm đại diện cho từng thư mục trên bản đồ
        foreach ($folders as $folder) {
            $folderId = (string) $folder['id'];
            $this->nodeMap[$folderId] = [
                'id' => $folderId,
                'kind' => 'folder',
                'name' => $folder['name'],
                'path' => $folderId === '__root__' ? '/' : substr($folderId, 4),
                'lang' => 'folder',
                'folderId' => $folder['parentId'] ?? $folderId,
                'depth' => $folder['depth'],
                'totalFiles' => $folder['totalFiles'],
                'inDegree' => 0,
                'outDegree' => 0,
            ];
        }
        // Tạo đường nối xương sống (spine edges) thể hiện cấu trúc cây thư mục và quyền chứa file
        foreach ($folders as $folder) {
            if ($folder['parentId'] !== null) {
                $this->edges[] = ['source' => $folder['parentId'], 'target' => $folder['id'], 'kind' => 'hierarchy', 'edgeType' => 'folder-tree'];
            }
            foreach ($folder['directFileIds'] as $childId) {
                $this->edges[] = ['source' => $folder['id'], 'target' => $childId, 'kind' => 'contain', 'edgeType' => 'folder-file'];
            }
        }

        // Thống kê số lượng nút theo từng ngôn ngữ/loại (PHP, JS, HTML, CSS, SQL, bảng DB, API...)
        $dbCount = count($this->dbTableMap);
        $langCounts = ['php' => 0, 'js' => 0, 'html' => 0, 'css' => 0, 'sql' => 0, 'db' => $dbCount, 'api' => $this->apiNodeCount, 'other' => 0];
        foreach ($files as $f) {
            $langCounts[$f['lang']] = ($langCounts[$f['lang']] ?? 0) + 1;
        }

        // Đếm riêng các cạnh phụ thuộc (không tính cạnh cấu trúc thư mục), cạnh API và cạnh khóa ngoại DB
        $totalDeps = 0;
        $totalApiCalls = 0;
        $totalFks = 0;
        foreach ($this->edges as $e) {
            if ($e['kind'] !== 'dependency') {
                continue;
            }
            $totalDeps++;
            if (!empty($e['isApi'])) {
                $totalApiCalls++;
            }
            if ($e['edgeType'] === 'db-fk') {
                $totalFks++;
            }
        }

        return [
            'projectName' => $rootName,
            'rootFolderId' => $this->registry->rootFolderId,
            'folders' => $folders,
            'nodes' => array_values($this->nodeMap),
            'edges' => $this->edges,
            'normalizedFiles' => array_map(
                static fn (array $f): array => [
                    'path' => $f['path'],
                    'content' => $f['content'],
                    'size' => $f['size'],
                    'isBinary' => $f['isBinary'],
                ],
                $files,
            ),
            'stats' => [
                'totalFiles' => count($files),
                'totalApiNodes' => $this->apiNodeCount,
                'totalApiCalls' => $totalApiCalls,
                'totalDbTables' => $dbCount,
                'totalForeignKeys' => $totalFks,
                'totalFolders' => max(0, count($folders) - 1),
                'totalDependencies' => $totalDeps,
                'totalEdges' => count($this->edges),
                'langCounts' => $langCounts,
            ],
        ];
    }

    /**
     * Chức năng: Phân tích một chuỗi endpoint API thành 3 thông tin gọn gàng để hiển thị trên sơ đồ: tên miền (`$host`), nhãn ngắn gọn tối đa 36 ký tự (`$label`), và cờ phân biệt API bên ngoài hay nội bộ (`$isExternal`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $cleanEp (chuỗi URL hoặc đường dẫn API đã cắt khoảng trắng).
     * - Đầu ra: Mảng 3 phần tử `[$host, $label, $isExternal]`.
     * Gọi đến đâu: PathUtils::isExternalUrl(), hàm PHP `preg_replace()`, `parse_url()`, `mb_strlen()`/`mb_substr()` (hoặc `strlen()`/`substr()`).
     * Cách hoạt động:
     * - Bước 1: Nếu là URL bên ngoài (`http://`, `https://`, `ws://`, `wss://`), tạm thay biểu thức `${...}` bằng `'param'` để `parse_url()` tách được `host` (+ `port` nếu có) và `path`; đánh dấu `$isExternal = true`.
     * - Bước 2: Nếu là đường dẫn nội bộ, cắt bỏ phần query `?a=1` để lấy phần đường dẫn làm nhãn.
     * - Bước 3: Nếu nhãn dài hơn 36 ký tự (ưu tiên tính theo ký tự UTF-8 nếu có extension `mbstring`), rút gọn còn 33 ký tự kèm dấu `…` để không làm tràn chữ trên canvas.
     *
     * @return array{0: string, 1: string, 2: bool}
     */
    private static function parseApiEndpointLabel(string $cleanEp): array
    {
        $host = 'api-routes';
        $label = $cleanEp;
        $isExternal = false;

        if (PathUtils::isExternalUrl($cleanEp)) {
            // Thay thế tạm biến template JS ${...} để parse_url() không bị lỗi cú pháp
            $sanitized = (string) preg_replace('/\$\{[^}]*\}/', 'param', $cleanEp);
            $parsed = parse_url($sanitized);
            if (is_array($parsed) && isset($parsed['host'])) {
                $host = $parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
                $pathname = $parsed['path'] ?? '/';
                $label = ($pathname === '/' || $pathname === '') ? $host : $pathname;
                $isExternal = true;
            }
        } else {
            $parts = explode('?', $cleanEp, 2);
            $label = $parts[0] !== '' ? $parts[0] : $cleanEp;
        }

        // Rút gọn nhãn dài quá 36 ký tự (hỗ trợ tiếng Việt UTF-8 nếu bật mbstring)
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($label, 'UTF-8') > 36) {
                $label = mb_substr($label, 0, 33, 'UTF-8') . '…';
            }
        } elseif (strlen($label) > 36) {
            $label = substr($label, 0, 33) . '…';
        }

        return [$host, $label, $isExternal];
    }
}
