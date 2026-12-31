<?php

declare(strict_types=1);

namespace App\Git\WorkingTree;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa đối tượng dữ liệu (DTO) `StatusEntry` — biểu diễn tình trạng hiện tại
 *   của ĐÚNG MỘT FILE trong kết quả `git status --porcelain=v1`.
 *   Git dùng đúng 2 ký tự đặt cạnh nhau để mô tả mỗi file:
 *     - Ký tự 1 (`$index`)   : trạng thái trong khu chờ commit (staging area — đã `git add`).
 *     - Ký tự 2 (`$worktree`): trạng thái trên ổ đĩa so với khu chờ (chưa `git add`).
 *   Ý nghĩa các mã chữ: `M` (sửa), `A` (thêm), `D` (xóa), `R` (đổi tên), `C` (sao chép),
 *   `U` (xung đột merge), `?` (file mới chưa theo dõi), `!` (bị ignore), `' '` (không đổi).
 *   Class còn cung cấp sẵn 4 hàm hỏi nhanh (`isStaged`, `isUnstaged`, `isUntracked`,
 *   `isConflicted`) để các nơi khác không phải tự ghi nhớ bảng mã ký tự của Git.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được khởi tạo bên trong `ReadWorkingTreeStatus::parse()`.
 *   - Được lưu trong `StatusResult::$entries`, được `StatusResult::paths()` dùng để phân
 *     nhóm file và được `StatusResult::toArray()` gọi `toArray()` khi trả JSON cho `/api/status`.
 *   - Không phụ thuộc hay gọi sang class ngoài nào.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Lưu 2 mã ký tự trạng thái, đường dẫn hiện tại và đường dẫn cũ (khi đổi tên/copy)
 *      dưới dạng chỉ đọc (`readonly`).
 *   2. Dịch 2 mã ký tự đó sang các câu hỏi đúng/sai dễ hiểu cho người dùng và giao diện.
 *   3. Chuyển toàn bộ thông tin (kèm 4 cờ đúng/sai) thành mảng qua `toArray()`.
 * =============================================================================
 */
final class StatusEntry
{
    /**
     * Chức năng:
     *   Khởi tạo bản ghi tình trạng cho một file duy nhất từ kết quả `git status`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $index    (string): 1 ký tự trạng thái trong khu chờ commit (staging area).
     *       + $worktree (string): 1 ký tự trạng thái trong thư mục làm việc trên đĩa.
     *       + $path     (string): Đường dẫn tương đối của file trong repo.
     *       + $oldPath  (string|null): Đường dẫn cũ nếu file vừa đổi tên (`R`) hoặc sao chép (`C`), ngược lại `null`.
     *   - Đầu ra: Đối tượng `StatusEntry` chỉ đọc (readonly).
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu trực tiếp 4 thuộc tính readonly.
     *
     * Cách hoạt động:
     *   - Bước 1: Gán 4 giá trị đầu vào vào các thuộc tính công khai chỉ đọc của đối tượng.
     */
    public function __construct(
        public readonly string $index,
        public readonly string $worktree,
        public readonly string $path,
        public readonly ?string $oldPath = null,
    ) {
    }

    /**
     * Chức năng:
     *   Kiểm tra xem file này đã có thay đổi nằm trong khu chờ commit (`git add`) hay chưa.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (bool) `true` nếu có thay đổi đã stage, `false` nếu không.
     *
     * Gọi đến đâu:
     *   - Dùng `in_array()` của PHP kiểm tra `$this->index`.
     *
     * Cách hoạt động:
     *   - Bước 1: Trả `true` khi ký tự `$this->index` không phải dấu cách `' '` (không đổi), `'?'` (chưa theo dõi) hay `'!'` (bị bỏ qua).
     */
    public function isStaged(): bool
    {
        return !in_array($this->index, [' ', '?', '!'], true);
    }

    /**
     * Chức năng:
     *   Kiểm tra xem file này có thay đổi trên đĩa nhưng CHƯA được `git add` hay không.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (bool) `true` nếu có thay đổi chưa stage, `false` nếu không.
     *
     * Gọi đến đâu:
     *   - Dùng `in_array()` của PHP kiểm tra `$this->worktree`.
     *
     * Cách hoạt động:
     *   - Bước 1: Trả `true` khi ký tự `$this->worktree` không thuộc `[' ', '?', '!']`.
     */
    public function isUnstaged(): bool
    {
        return !in_array($this->worktree, [' ', '?', '!'], true);
    }

    /**
     * Chức năng:
     *   Kiểm tra xem file này có phải là file hoàn toàn mới mà Git chưa từng theo dõi hay không.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (bool) `true` nếu là file untracked (cả hai ký tự đều là `'?'`), ngược lại `false`.
     *
     * Gọi đến đâu:
     *   - Chỉ so sánh `$this->index` và `$this->worktree` với `'?'`.
     *
     * Cách hoạt động:
     *   - Bước 1: Trả `true` khi `$this->index === '?' && $this->worktree === '?'`.
     */
    public function isUntracked(): bool
    {
        return $this->index === '?' && $this->worktree === '?';
    }

    /**
     * Chức năng:
     *   Kiểm tra xem file này có đang ở trạng thái xung đột gộp nhánh (merge conflict)
     *   cần người dùng tự giải quyết hay không.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (bool) `true` nếu cặp ký tự `index + worktree` nằm trong 7 cặp mã xung đột của Git.
     *
     * Gọi đến đâu:
     *   - Dùng `in_array()` kiểm tra chuỗi ghép `$this->index . $this->worktree`.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghép 2 ký tự trạng thái và đối chiếu với 7 mã xung đột chuẩn của `git status --porcelain`:
     *     `DD` (cả hai đều xóa), `AA` (cả hai cùng thêm), `UU` (cả hai cùng sửa), `AU`/`UA`/`DU`/`UD` (một bên sửa/thêm/xóa, bên kia xung đột).
     */
    public function isConflicted(): bool
    {
        return in_array($this->index . $this->worktree, [
            'DD', 'AU', 'UD', 'UA', 'DU', 'AA', 'UU',
        ], true);
    }

    /**
     * Chức năng:
     *   Chuyển đổi đối tượng `StatusEntry` sang mảng kết hợp (`key => value`) để gửi về giao diện web,
     *   đính kèm sẵn 4 cờ phân loại `staged`, `unstaged`, `untracked`, `conflicted`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (array) Mảng gồm 8 khóa thông tin đầy đủ của file.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->isStaged()`, `$this->isUnstaged()`, `$this->isUntracked()`, `$this->isConflicted()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Đóng gói 4 thuộc tính gốc cùng kết quả 4 hàm phân loại vào mảng và trả về.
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
