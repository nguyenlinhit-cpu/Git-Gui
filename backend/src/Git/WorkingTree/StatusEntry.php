<?php
/**
 * Làm gì: Giữ loại thay đổi của một tệp và nhận biết tệp đã được chọn hay đang xung đột.
 */


declare(strict_types=1);

namespace App\Git\WorkingTree;


final class StatusEntry
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để giữ loại thay đổi của một tệp và nhận biết tệp đã được chọn hay đang xung đột.
     */
    public function __construct(
        public readonly string $index,
        public readonly string $worktree,
        public readonly string $path,
        public readonly ?string $oldPath = null,
    ) {
    }

    /**
     * Làm gì: Kiểm tra xem tệp này đã có thay đổi nằm trong khu chờ bản lưu (git add) hay chưa.
     */
    public function isStaged(): bool
    {
        return !in_array($this->index, [' ', '?', '!'], true);
    }

    /**
     * Làm gì: Kiểm tra xem tệp này có thay đổi trên đĩa nhưng CHƯA được git add hay không.
     */
    public function isUnstaged(): bool
    {
        return !in_array($this->worktree, [' ', '?', '!'], true);
    }

    /**
     * Làm gì: Kiểm tra xem tệp này có phải là tệp hoàn toàn mới mà Git chưa từng theo dõi hay không.
     */
    public function isUntracked(): bool
    {
        return $this->index === '?' && $this->worktree === '?';
    }

    /**
     * Làm gì: Kiểm tra xem tệp này có đang ở trạng thái xung đột gộp nhánh (merge conflict) cần người dùng tự giải quyết hay không.
     * Cách làm:
     * 1. Ghép 2 ký tự trạng thái và đối chiếu với 7 mã xung đột chuẩn của git status --porcelain: DD (cả hai đều xóa), AA (cả hai cùng thêm), UU (cả hai cùng sửa), AU/UA/DU/UD (một bên sửa/thêm/xóa, bên kia xung đột).
     */
    public function isConflicted(): bool
    {
        return in_array($this->index . $this->worktree, [
            'DD', 'AU', 'UD', 'UA', 'DU', 'AA', 'UU',
        ], true);
    }

    /**
     * Làm gì: Chuyển đổi đối tượng phần hỗ trợ tương ứng sang mảng kết hợp (key => value) để gửi về giao diện web, đính kèm sẵn 4 cờ phân loại staged, unstaged, untracked, conflicted.
     * Cách làm:
     * 1. Đóng gói 4 thông tin được giữ gốc cùng kết quả 4 hàm phân loại vào mảng và đưa ra kết quả.
     */
    public function toArray(): array
    {
        return [
            'index' => $this->index,
            'worktree' => $this->worktree,
            'path' => $this->path,
            'oldPath' => $this->oldPath,
            'staged' => $this->isStaged(),
            'unstaged' => $this->isUnstaged(),
            'untracked' => $this->isUntracked(),
            'conflicted' => $this->isConflicted(),
        ];
    }
}
