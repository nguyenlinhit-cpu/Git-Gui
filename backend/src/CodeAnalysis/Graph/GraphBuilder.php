<?php
/**
 * Làm gì: Tạo các điểm và đường nối của sơ đồ từ tệp, địa chỉ gọi và bảng dữ liệu.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Graph/FolderRegistry.php: ghi nhớ cây thư mục và cộng số tệp, số liên kết cho từng thư mục.
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
 */


declare(strict_types=1);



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
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo các điểm và đường nối của sơ đồ từ tệp, địa chỉ gọi và bảng dữ liệu.
     */
    public function __construct(string $rootName)
    {
        $this->registry = new FolderRegistry($rootName);
    }

    /**
     * Làm gì: Thêm một tệp vào sơ đồ và gắn vào thư mục chứa tệp.
     * Cách làm:
     * 1. Tạo thông tin nhận diện, loại tệp và số dòng.
     * 2. Thêm điểm đại diện cho tệp và ghi nhận vào đúng thư mục.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     * - backend/src/CodeAnalysis/Graph/FolderRegistry.php: ghi nhớ cây thư mục và cộng số tệp, số liên kết cho từng thư mục.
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
     * Làm gì: Ghi đường nối từ phần gọi đến phần được.
     * Cách làm:
     * 1. Xác định điểm đầu, điểm cuối và vị trí lời.
     * 2. Nếu đường nối đã có thì gom thêm chi tiết, tránh vẽ chồng đường giống nhau.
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
     * Làm gì: Tạo mới (hoặc cập nhật nếu đã có) một nút đại diện cho API địa chỉ gọi (có thể là API ngoài như api.github.com hoặc route nội bộ chưa khớp tệp) và gom nó vào thư mục ảo external_api/<host> hoặc api_endpoints.
     * Cách làm:
     * 1. Gọi để tách tên miền host, nhãn hiển thị ngắn label và cờ thông tin cần.
     * 2. Sinh ID duy nhất dạng api:<host>:<label> (nếu API ngoài) hoặc api:route:<label> (nếu route nội bộ).
     * 3. Nếu nút API này đã tồn tại -> bổ sung thêm phương thức HTTP và chuỗi địa chỉ gọi chưa có rồi đưa ra kết quả ID.
     * 4. Nếu chưa tồn tại -> tạo thư mục ảo phù hợp, tạo nút kind = 'api', tăng bộ đếm phần hỗ trợ đang dùng, gắn vào thư mục ảo và đưa ra kết quả ID.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Graph/FolderRegistry.php: ghi nhớ cây thư mục và cộng số tệp, số liên kết cho từng thư mục.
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
     * Làm gì: Tạo hoặc bổ sung điểm đại diện cho bảng dữ liệu.
     * Cách làm:
     * 1. Tìm bảng đã biết hoặc tạo bảng mới trong nhóm dữ liệu.
     * 2. Gom thông tin về cột, khóa và nơi tạo bảng để hiển thị.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
     * - backend/src/CodeAnalysis/Graph/FolderRegistry.php: ghi nhớ cây thư mục và cộng số tệp, số liên kết cho từng thư mục.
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
     * Làm gì: Hoàn tất cây thư mục và thống kê của sơ đồ.
     * Cách làm:
     * 1. Đồng bộ thông tin bảng dữ liệu sau khi các phần phân tích đã chạy.
     * 2. Gán màu thư mục và tạo đường nối thể hiện cây thư mục.
     * 3. Gom các điểm, đường nối và số lượng thành kết quả cuối.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Graph/FolderRegistry.php: ghi nhớ cây thư mục và cộng số tệp, số liên kết cho từng thư mục.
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
     * Làm gì: Rút gọn một địa chỉ gọi thành nhãn dễ đọc trên sơ đồ.
     * Cách làm:
     * 1. Tách tên máy và phần đường dẫn, nhận biết địa chỉ bên ngoài dự án.
     * 2. Bỏ phần tìm kiếm và rút ngắn nhãn quá dài.
     * 3. Giữ thông tin địa chỉ đầy đủ để phần xem chi tiết vẫn dùng được.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
