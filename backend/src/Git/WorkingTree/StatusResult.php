<?php

declare(strict_types=1);

namespace App\Git\WorkingTree;

/*
 * TOÀN BỘ TÌNH TRẠNG CỦA REPO (kết quả `git status`), đã được sắp xếp gọn gàng.
 *
 * Gồm: đang ở nhánh nào, nhánh đó liên kết với nhánh nào trên máy chủ từ xa (upstream),
 * đang đi trước/sau bao nhiêu commit, và danh sách tình trạng từng file (StatusEntry).
 */
final class StatusResult
{
    /**
     * @param string|null       $branch   Tên nhánh hiện tại (null = không ở nhánh nào, "detached HEAD").
     * @param string|null       $upstream Nhánh từ xa tương ứng, vd. "origin/main" (null = chưa liên kết).
     * @param int               $ahead    Số commit ở máy bạn mà máy chủ từ xa chưa có.
     * @param int               $behind   Số commit trên máy chủ từ xa mà máy bạn chưa có.
     * @param list<StatusEntry> $entries  Tình trạng từng file.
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
     * Lọc ra tên các file theo nhóm. Bật (true) nhóm nào thì lấy file thuộc nhóm đó.
     * Ví dụ: paths(true, false, false, false) = chỉ lấy các file đã `git add`.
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

    // Đổi sang dạng gửi cho trang web, chia sẵn 4 nhóm: đã add / chưa add / file mới / xung đột.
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
