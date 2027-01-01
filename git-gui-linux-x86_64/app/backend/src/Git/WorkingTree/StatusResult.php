<?php
/**
 * Làm gì: Gom trạng thái nhánh và các nhóm tệp thay đổi cho giao diện.
 * Dùng đến:
 * - backend/src/Git/WorkingTree/StatusEntry.php: giữ loại thay đổi của một tệp và nhận biết tệp đã được chọn hay đang xung đột.
 */


declare(strict_types=1);

namespace App\Git\WorkingTree;


final class StatusResult
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để gom trạng thái nhánh và các nhóm tệp thay đổi cho giao diện.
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
     * Làm gì: Lấy danh sách đường dẫn không trùng trong nhóm tệp yêu cầu.
     * Cách làm:
     * 1. Chọn nhóm thay đổi người gọi cần xem.
     * 2. Lấy đường dẫn của từng tệp và loại mục trùng.
     * Dùng đến:
     * - backend/src/Git/WorkingTree/StatusEntry.php: giữ loại thay đổi của một tệp và nhận biết tệp đã được chọn hay đang xung đột.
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
     * Làm gì: Chuyển toàn bộ trạng thái kho sang mảng kết hợp (key => value) để gửi JSON (văn bản dữ liệu theo tên và giá trị) về trang web, chia sẵn 4 nhóm danh sách đường dẫn và mảng chi tiết từng tệp.
     * Cách làm:
     * 1. Gom thông tin nhánh và số bản lưu lệch (ahead/behind).
     * 2. Gọi phần hỗ trợ đang dùng tách sẵn 4 danh sách tệp theo nhóm để giao diện hiển thị ngay không cần lọc lại.
     * 3. Biến đổi toàn bộ phần hỗ trợ đang dùng thành mảng chi tiết dưới khóa 'danh sách tệp' và đưa ra kết quả.
     * Dùng đến:
     * - backend/src/Git/WorkingTree/StatusEntry.php: giữ loại thay đổi của một tệp và nhận biết tệp đã được chọn hay đang xung đột.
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
