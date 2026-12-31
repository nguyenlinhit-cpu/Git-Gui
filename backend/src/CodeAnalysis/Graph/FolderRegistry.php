<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này đóng vai trò như "sổ quản lý cây thư mục" cho sơ đồ phân tích mã
 * nguồn (Codebase Constellation). Khi phân tích một dự án, các file nằm rải
 * rác trong nhiều cấp thư mục con khác nhau; class này sẽ tự động dựng lại
 * toàn bộ cây thư mục cha-con từ thư mục gốc (`__root__`), ghi nhận file nào
 * nằm trực tiếp trong thư mục nào, tô màu phân biệt cho từng cụm (cluster)
 * thư mục trên bản đồ, và đếm tổng số file (bao gồm cả file trong các thư mục
 * con cháu bên trong).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `GraphBuilder` (lưu làm thuộc tính `$registry`) và gián tiếp
 *   từ `AnalyzeCodebaseService` (để đăng ký thêm các thư mục rỗng).
 * - Gọi tới:
 *   + `PathUtils::dirname()` và `PathUtils::basename()`: Tách tên thư mục cha
 *     và tên thư mục hiện tại từ đường dẫn dạng `a/b/c`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Khi khởi tạo, tạo sẵn nút thư mục gốc `__root__` ở độ sâu 0.
 * Bước 2: Mỗi khi có file hoặc thư mục con được thêm, `ensureFolder()` đệ quy
 *         tạo đủ mọi thư mục cha trung gian còn thiếu.
 * Bước 3: `addDirectFile()` ghi nhận các nút (file/API/DB) nằm trực tiếp trong thư mục.
 * Bước 4: Cuối quá trình phân tích, `assignColors()` tô màu theo nhánh cây và
 *         `aggregate()` cộng dồn toàn bộ file con cháu cho từng thư mục.
 * ============================================================================
 */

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
     * Chức năng: Khởi tạo sổ đăng ký thư mục với một thư mục gốc duy nhất đại diện cho toàn bộ dự án.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $rootName (tên hiển thị của thư mục gốc / tên dự án).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo đối tượng).
     * Gọi đến đâu: $this->makeFolder().
     * Cách hoạt động:
     * - Bước 1: Đặt mã định danh thư mục gốc cố định là `'__root__'`.
     * - Bước 2: Gọi `makeFolder()` tạo bản ghi cho thư mục gốc với `parentId = null` và `depth = 0`.
     */
    public function __construct(string $rootName)
    {
        $this->rootFolderId = '__root__';
        $this->makeFolder($this->rootFolderId, $rootName, null, 0);
    }

    /**
     * Chức năng: Đảm bảo một đường dẫn thư mục (ví dụ `src/api/v1`) đã tồn tại trong sổ đăng ký; nếu chưa có thì tự động tạo nó cùng toàn bộ các thư mục cha còn thiếu.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $folderPath (đường dẫn tương đối của thư mục; chuỗi rỗng `''` tương ứng thư mục gốc).
     * - Đầu ra: Chuỗi ID của thư mục (`'__root__'` hoặc `'dir:...'`).
     * Gọi đến đâu: $this->ensureFolder() (đệ quy), PathUtils::dirname(), PathUtils::basename(), $this->makeFolder().
     * Cách hoạt động:
     * - Bước 1: Nếu đường dẫn rỗng -> trả về luôn ID thư mục gốc `'__root__'`.
     * - Bước 2: Tạo ID dạng `'dir:' . $folderPath`; nếu đã tồn tại thì trả về ngay để tránh tạo trùng.
     * - Bước 3: Gọi đệ quy `ensureFolder()` cho thư mục cha (`PathUtils::dirname($folderPath)`) để chắc chắn cha đã tồn tại và lấy độ sâu của cha.
     * - Bước 4: Tạo bản ghi thư mục mới ở độ sâu `parentDepth + 1`, nối ID mới vào danh sách `childFolderIds` của thư mục cha và trả về ID.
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
     * Chức năng: Ghi nhận một nút (file, API hoặc bảng DB) nằm trực tiếp trong một thư mục cụ thể.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $folderId (ID thư mục chứa), $nodeId (ID của nút con trực tiếp).
     * - Đầu ra: Không trả về giá trị; thêm `$nodeId` vào mảng `directFileIds` của thư mục.
     * Gọi đến đâu: Chỉ cập nhật trực tiếp mảng nội bộ `$this->folders`.
     * Cách hoạt động:
     * - Bước 1: Đẩy `$nodeId` vào cuối danh sách `directFileIds` của thư mục có mã `$folderId`.
     */
    public function addDirectFile(string $folderId, string $nodeId): void
    {
        $this->folders[$folderId]['directFileIds'][] = $nodeId;
    }

    /**
     * Chức năng: Lấy độ sâu phân cấp (level) của một thư mục trong cây dự án (thư mục gốc có độ sâu là 0).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $folderId (ID thư mục cần tra cứu).
     * - Đầu ra: Số nguyên độ sâu của thư mục.
     * Gọi đến đâu: Chỉ đọc từ mảng nội bộ `$this->folders`.
     * Cách hoạt động:
     * - Bước 1: Truy xuất trường `'depth'` của thư mục theo `$folderId` và ép kiểu sang `int`.
     */
    public function getDepth(string $folderId): int
    {
        return (int) $this->folders[$folderId]['depth'];
    }

    /**
     * Chức năng: Tự động gán bảng màu (viền, nền, nhãn) cho từng cụm thư mục trong cây sao cho các nhánh thư mục khác nhau có màu sắc trực quan, dễ phân biệt trên bản đồ chòm sao.
     * Đầu vào / Đầu ra:
     * - Đầu vào: Không có tham số.
     * - Đầu ra: Không trả về giá trị; cập nhật trường `colorIndex` và `color` cho toàn bộ thư mục trong `$this->folders`.
     * Gọi đến đâu: Hàm đệ quy nội bộ `$visit` và hằng số bảng màu `self::CLUSTER_PALETTE`.
     * Cách hoạt động:
     * - Bước 1: Định nghĩa hàm đệ quy `$visit($folderId, $idx)` gán màu theo công thức xoay vòng trong `CLUSTER_PALETTE`.
     * - Bước 2: Với các thư mục cấp 1 (con trực tiếp của gốc, `depth === 0`), cấp lần lượt từng màu khác nhau qua biến `$branchIdx++`.
     * - Bước 3: Với các thư mục con sâu hơn, xoay chỉ số màu dựa trên màu của cha cộng vị trí con `($idx + $i + 1) % $paletteCount` để các thư mục anh em không bị trùng màu nhau.
     * - Bước 4: Bắt đầu duyệt từ thư mục gốc `$this->rootFolderId` với chỉ số màu khởi đầu là 1.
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
     * Chức năng: Tổng hợp đệ quy toàn bộ danh sách file (cả trực tiếp lẫn nằm trong mọi thư mục con cháu) và đếm `totalFiles` cho từng thư mục.
     * Đầu vào / Đầu ra:
     * - Đầu vào: Không có tham số.
     * - Đầu ra: Không trả về giá trị; điền đầy đủ 2 trường `allFileIds` và `totalFiles` cho mọi thư mục trong `$this->folders`.
     * Gọi đến đâu: Hàm đệ quy nội bộ `$visit` và hàm PHP `array_push()`, `count()`.
     * Cách hoạt động:
     * - Bước 1: Bắt đầu từ các file trực tiếp (`directFileIds`) của thư mục hiện tại.
     * - Bước 2: Duyệt từng thư mục con, gọi đệ quy `$visit($cid)` để lấy toàn bộ file bên trong rồi gộp vào mảng `$all`.
     * - Bước 3: Lưu `$all` vào `allFileIds` và số lượng vào `totalFiles`, sau đó trả ngược mảng `$all` lên cho thư mục cha tiếp tục cộng dồn.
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
     * Chức năng: Xuất toàn bộ danh sách các thư mục đã đăng ký dưới dạng mảng tuần tự (list) để gửi sang frontend JSON.
     * Đầu vào / Đầu ra:
     * - Đầu vào: Không có tham số.
     * - Đầu ra: Mảng danh sách (đánh chỉ mục từ 0) chứa thông tin đầy đủ của tất cả các thư mục.
     * Gọi đến đâu: Hàm PHP `array_values()`.
     * Cách hoạt động:
     * - Bước 1: Gọi `array_values($this->folders)` để bỏ khóa chuỗi ID và trả về mảng tuần tự chuẩn JSON array.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return array_values($this->folders);
    }

    /**
     * Chức năng: Khởi tạo cấu trúc dữ liệu mặc định cho một thư mục mới và lưu vào bảng `$this->folders`.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $id (mã định danh thư mục), $name (tên hiển thị), $parentId (ID thư mục cha hoặc null nếu là gốc), $depth (độ sâu).
     * - Đầu ra: Không trả về giá trị; tạo một phần tử mới trong `$this->folders[$id]`.
     * Gọi đến đâu: Tham chiếu hằng số `self::CLUSTER_PALETTE[0]`.
     * Cách hoạt động:
     * - Bước 1: Tạo mảng liên kết với các mảng con rỗng (`childFolderIds`, `directFileIds`, `allFileIds`), bộ đếm bằng 0 và màu mặc định ban đầu.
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
