<?php

declare(strict_types=1);

namespace App\Git\WorkingTree;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa đối tượng dữ liệu (DTO) `StatusResult` — bản báo cáo tổng thể về
 *   tình trạng hiện tại của repo sau khi chạy `git status`.
 *   Báo cáo bao gồm thông tin nhánh hiện tại (`branch`), nhánh remote đang theo dõi
 *   (`upstream`), số commit đi trước/đi sau remote (`ahead`/`behind`), cùng toàn bộ
 *   danh sách chi tiết từng file thay đổi (`entries`). Ngoài ra còn hỗ trợ gom sẵn
 *   các đường dẫn file thành 4 nhóm rõ ràng: đã add (`staged`), chưa add (`unstaged`),
 *   file mới (`untracked`) và file xung đột (`conflicted`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được tạo và trả về bởi `ReadWorkingTreeStatus::parse()`.
 *   - Được gọi `toArray()` tại Router/API (endpoint `/api/status`) và trong
 *     `InitializeRepository::runWithAddAll()`.
 *   - Gọi tới các phương thức phân loại (`isStaged`, `isUnstaged`, `isUntracked`,
 *     `isConflicted`) và `toArray()` của từng `StatusEntry` bên trong `$this->entries`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Lưu thông tin nhánh và danh sách `StatusEntry` dưới dạng chỉ đọc (`readonly`).
 *   2. Cung cấp hàm lọc `paths(...)` để lấy nhanh tên file thuộc bất kỳ tổ hợp nhóm nào.
 *   3. Cung cấp hàm `toArray()` đóng gói toàn bộ thông tin nhánh, 4 danh sách đường dẫn
 *      đã chia nhóm và danh sách `files` chi tiết để trả JSON cho giao diện web.
 * =============================================================================
 */
final class StatusResult
{
    /**
     * Chức năng:
     *   Khởi tạo bản báo cáo trạng thái tổng thể của một repo Git.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $branch   (string|null): Tên nhánh hiện tại (`null` nếu đang detached HEAD).
     *       + $upstream (string|null): Nhánh từ xa liên kết, vd. `"origin/main"` (`null` nếu chưa liên kết).
     *       + $ahead    (int): Số commit mới ở máy mà nhánh upstream chưa có.
     *       + $behind   (int): Số commit mới trên upstream mà máy chưa kéo về.
     *       + $entries  (list<StatusEntry>): Danh sách trạng thái từng file thay đổi.
     *   - Đầu ra: Đối tượng `StatusResult` chỉ đọc (readonly).
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu trực tiếp 5 thuộc tính readonly.
     *
     * Cách hoạt động:
     *   - Bước 1: Gán 5 giá trị đầu vào vào các thuộc tính công khai chỉ đọc của đối tượng.
     */
    public function __construct(
        public readonly ?string $branch,
        public readonly ?string $upstream,
        public readonly int $ahead,
        public readonly int $behind,
        public readonly array $entries,
    ) {
    }

    /**
     * Chức năng:
     *   Lọc và trả về danh sách đường dẫn của những file thỏa mãn ít nhất một trong các nhóm
     *   được bật cờ `true` (đã stage, chưa stage, file mới, hoặc xung đột).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $staged     (bool): `true` để lấy các file đã `git add`.
     *       + $unstaged   (bool): `true` để lấy các file có sửa đổi chưa `git add`.
     *       + $untracked  (bool): `true` để lấy các file mới chưa được Git theo dõi.
     *       + $conflicted (bool): `true` để lấy các file đang xung đột merge.
     *   - Đầu ra: (list<string>) Danh sách đường dẫn file khớp điều kiện lọc.
     *
     * Gọi đến đâu:
     *   - Gọi `StatusEntry::isStaged()`, `isUnstaged()`, `isUntracked()`, `isConflicted()` trên từng phần tử của `$this->entries`.
     *
     * Cách hoạt động:
     *   - Bước 1: Duyệt tuần tự qua từng `$entry` trong `$this->entries`.
     *   - Bước 2: Nếu `$entry` khớp bất kỳ nhóm nào đang được bật `true` thì đưa `$entry->path` vào mảng kết quả `$paths`.
     *   - Bước 3: Trả về danh sách `$paths`.
     *
     * @return list<string>
     */
    public function paths(bool $staged, bool $unstaged, bool $untracked, bool $conflicted): array
    {
        $paths = [];
        foreach ($this->entries as $entry) {
            $match = ($staged && $entry->isStaged())
                || ($unstaged && $entry->isUnstaged())
                || ($untracked && $entry->isUntracked())
                || ($conflicted && $entry->isConflicted());
            if ($match) {
                $paths[] = $entry->path;
            }
        }

        return $paths;
    }

    /**
     * Chức năng:
     *   Chuyển toàn bộ trạng thái repo sang mảng kết hợp (`key => value`) để gửi JSON
     *   về trang web, chia sẵn 4 nhóm danh sách đường dẫn và mảng chi tiết từng file.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (array) Gồm `branch`, `upstream`, `ahead`, `behind`, 4 mảng đường dẫn
     *     (`staged`, `unstaged`, `untracked`, `conflicted`) và mảng chi tiết `files`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->paths(...)` 4 lần cho từng nhóm trạng thái.
     *   - Gọi `array_map()` kèm `StatusEntry::toArray()` cho từng file trong `$this->entries`.
     *
     * Cách hoạt động:
     *   - Bước 1: Gom thông tin nhánh và số commit lệch (`ahead`/`behind`).
     *   - Bước 2: Gọi `$this->paths()` tách sẵn 4 danh sách file theo nhóm để giao diện hiển thị ngay không cần lọc lại.
     *   - Bước 3: Biến đổi toàn bộ `$this->entries` thành mảng chi tiết dưới khóa `'files'` và trả về.
     */
    public function toArray(): array
    {
        return [
            'branch' => $this->branch,
            'upstream' => $this->upstream,
            'ahead' => $this->ahead,
            'behind' => $this->behind,
            'staged' => $this->paths(true, false, false, false),
            'unstaged' => $this->paths(false, true, false, false),
            'untracked' => $this->paths(false, false, true, false),
            'conflicted' => $this->paths(false, false, false, true),
            'files' => array_map(
                static fn (StatusEntry $entry): array => $entry->toArray(),
                $this->entries,
            ),
        ];
    }
}
