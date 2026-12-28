<?php

declare(strict_types=1);

namespace App\Git\WorkingTree;

/*
 * TÌNH TRẠNG CỦA MỘT FILE (một dòng trong kết quả `git status`).
 *
 * Git ghi tình trạng mỗi file bằng 2 chữ cái:
 *   - Chữ thứ 1 ($index)   : tình trạng trong "khu chờ commit" (staging area) — tức là đã `git add` chưa.
 *   - Chữ thứ 2 ($worktree): tình trạng trong thư mục bạn đang sửa, so với khu chờ.
 * Ý nghĩa các chữ: M = đã sửa, A = mới thêm, D = đã xoá, R = đổi tên, C = sao chép,
 *   U = đang xung đột, ? = file mới git chưa theo dõi, ! = bị bỏ qua, ' ' (dấu cách) = không đổi.
 * Ví dụ: "M " = đã sửa và đã add;  " M" = đã sửa nhưng chưa add;  "??" = file mới chưa add.
 */
final class StatusEntry
{
    /**
     * @param string      $index    Chữ cái tình trạng trong khu chờ commit.
     * @param string      $worktree Chữ cái tình trạng trong thư mục làm việc.
     * @param string      $path     Tên (đường dẫn) file.
     * @param string|null $oldPath  Tên cũ, nếu file bị đổi tên/sao chép; không thì null.
     */
    public function __construct(
        public readonly string $index,
        public readonly string $worktree,
        public readonly string $path,
        public readonly ?string $oldPath = null,
    ) {
    }

    // File đã được `git add` (đã nằm trong khu chờ commit) chưa?
    // Có, khi chữ thứ 1 là một thay đổi thật (không phải dấu cách, '?' hay '!').
    public function isStaged(): bool
    {
        return !in_array($this->index, [' ', '?', '!'], true);
    }

    // File có thay đổi mà CHƯA được `git add` không? (xét chữ thứ 2, cùng quy tắc như trên)
    public function isUnstaged(): bool
    {
        return !in_array($this->worktree, [' ', '?', '!'], true);
    }

    // File hoàn toàn mới, git chưa từng theo dõi? (git ghi là "??")
    public function isUntracked(): bool
    {
        return $this->index === '?' && $this->worktree === '?';
    }

    // File đang bị "xung đột"? Xảy ra khi gộp 2 nhánh mà cả hai cùng sửa một chỗ,
    // git không biết giữ bên nào và cần người dùng tự quyết. Đây là các cặp chữ git dùng cho trường hợp đó.
    public function isConflicted(): bool
    {
        return in_array($this->index . $this->worktree, [
            'DD', 'AU', 'UD', 'UA', 'DU', 'AA', 'UU',
        ], true);
    }

    // Đổi sang dạng danh sách "tên => giá trị" để gửi cho trang web, kèm sẵn các câu trả lời có/không ở trên.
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
