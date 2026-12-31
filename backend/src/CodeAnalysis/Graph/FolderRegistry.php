<?php
/**
 * Làm gì: Ghi nhớ cây thư mục và cộng số tệp, số liên kết cho từng thư mục.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\Graph;

use App\CodeAnalysis\Paths\PathUtils;

// Manages the hierarchical folder registry, cluster palette colors, and recursive file counts.
final class FolderRegistry
{
    /** @var list<array{stroke: string, fill: string, label: string}> */
    private const CLUSTER_PALETTE = [
        ['stroke' => '#22d3ee', 'fill' => 'rgba(34, 211, 238, 0.08)', 'label' => '#38bdf8'],
        ['stroke' => '#94a3b8', 'fill' => 'rgba(148, 163, 184, 0.08)', 'label' => '#cbd5e1'],
        ['stroke' => '#f59e0b', 'fill' => 'rgba(245, 158, 11, 0.08)', 'label' => '#fbbf24'],
        ['stroke' => '#818cf8', 'fill' => 'rgba(129, 140, 248, 0.09)', 'label' => '#a5b4fc'],
        ['stroke' => '#10b981', 'fill' => 'rgba(16, 185, 129, 0.08)', 'label' => '#34d399'],
        ['stroke' => '#f472b6', 'fill' => 'rgba(244, 114, 182, 0.08)', 'label' => '#f9a8d4'],
        ['stroke' => '#60a5fa', 'fill' => 'rgba(96, 165, 250, 0.08)', 'label' => '#93c5fd'],
    ];

    /** @var array<string, array<string, mixed>> */
    private array $folders = [];

    public readonly string $rootFolderId;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để ghi nhớ cây thư mục và cộng số tệp, số liên kết cho từng thư mục.
     */
    public function __construct(string $rootName)
    {
        $this->rootFolderId = '__root__';
        $this->makeFolder($this->rootFolderId, $rootName, null, 0);
    }

    /**
     * Làm gì: Ghi nhớ một thư mục và các thư mục cha còn thiếu.
     * Cách làm:
     * 1. Làm sạch đường dẫn cần thêm.
     * 2. Nếu đã biết thư mục thì dùng lại, nếu chưa thì tạo các cấp cha trước.
     * 3. Gắn thư mục mới vào đúng nơi trong cây.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     */
    public function ensureFolder(string $folderPath): string
    {
        if ($folderPath === '') {
            return $this->rootFolderId;
        }
        $id = 'dir:' . $folderPath;
        if (isset($this->folders[$id])) {
            return $id;
        }
        // Đệ quy đảm bảo thư mục cha tồn tại trước khi tạo thư mục con
        $parentId = $this->ensureFolder(PathUtils::dirname($folderPath));
        $parentDepth = (int) $this->folders[$parentId]['depth'];
        $this->makeFolder($id, PathUtils::basename($folderPath), $parentId, $parentDepth + 1);
        $this->folders[$parentId]['childFolderIds'][] = $id;
        return $id;
    }

    /**
     * Làm gì: Ghi nhận một nút (tệp, API hoặc bảng DB) nằm trực tiếp trong một thư mục cụ thể.
     */
    public function addDirectFile(string $folderId, string $nodeId): void
    {
        $this->folders[$folderId]['directFileIds'][] = $nodeId;
    }

    /**
     * Làm gì: Lấy độ sâu phân cấp (level) của một thư mục trong cây dự án (thư mục gốc có độ sâu là 0).
     */
    public function getDepth(string $folderId): int
    {
        return (int) $this->folders[$folderId]['depth'];
    }

    /**
     * Làm gì: Chọn màu giúp phân biệt các nhánh thư mục trên sơ đồ.
     * Cách làm:
     * 1. Đọc từng thư mục theo vị trí trong cây.
     * 2. Gán màu viền, nền và chữ nhất quán cho các thư mục cùng nhánh.
     */
    public function assignColors(): void
    {
        $branchIdx = 0;
        $paletteCount = count(self::CLUSTER_PALETTE);

        $visit = function (string $folderId, int $idx) use (&$visit, &$branchIdx, $paletteCount): void {
            $this->folders[$folderId]['colorIndex'] = $idx;
            $this->folders[$folderId]['color'] = self::CLUSTER_PALETTE[$idx % $paletteCount];
            $depth = (int) $this->folders[$folderId]['depth'];
            foreach ($this->folders[$folderId]['childFolderIds'] as $i => $cid) {
                // Nhánh cấp 1 lấy màu tuần tự từ bảng màu; nhánh sâu hơn dịch chuyển màu so với thư mục cha
                $nextIdx = $depth === 0 ? $branchIdx++ : ($idx + $i + 1) % $paletteCount;
                $visit($cid, $nextIdx);
            }
        };

        $visit($this->rootFolderId, 1);
    }

    /**
     * Làm gì: Cộng số tệp và liên kết từ thư mục con lên thư mục cha.
     * Cách làm:
     * 1. Đi lần lượt từ các thư mục con sâu nhất.
     * 2. Gom tệp nằm trực tiếp và tệp thuộc các cấp con.
     * 3. Ghi số lượng tổng để phần hiển thị dùng tiếp.
     */
    public function aggregate(): void
    {
        $visit = function (string $folderId) use (&$visit): array {
            $all = $this->folders[$folderId]['directFileIds'];
            foreach ($this->folders[$folderId]['childFolderIds'] as $cid) {
                array_push($all, ...$visit($cid));
            }
            $this->folders[$folderId]['allFileIds'] = $all;
            $this->folders[$folderId]['totalFiles'] = count($all);
            return $all;
        };

        $visit($this->rootFolderId);
    }

    /**
     * Làm gì: Xuất toàn bộ danh sách các thư mục đã đăng ký dưới dạng mảng tuần tự (list) để gửi sang giao diện JSON (văn bản dữ liệu theo tên và giá trị).
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return array_values($this->folders);
    }

    /**
     * Làm gì: Tạo bộ thông tin ban đầu cho một thư mục.
     * Cách làm:
     * 1. Chuẩn bị tên, đường dẫn, cấp cha và vị trí trong cây.
     * 2. Bắt đầu với danh sách tệp, thư mục con và số lượng trống.
     */
    private function makeFolder(string $id, string $name, ?string $parentId, int $depth): void
    {
        $this->folders[$id] = [
            'id' => $id,
            'name' => $name,
            'parentId' => $parentId,
            'depth' => $depth,
            'childFolderIds' => [],
            'directFileIds' => [],
            'allFileIds' => [],
            'totalFiles' => 0,
            'colorIndex' => 0,
            'color' => self::CLUSTER_PALETTE[0],
        ];
    }
}
