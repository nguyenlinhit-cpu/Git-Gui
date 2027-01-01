<?php
/**
 * Làm gì: Đọc các tệp mới, tệp thay đổi và tệp đang có xung đột trong kho Git.
 * Dùng đến:
 * - backend/src/Git/WorkingTree/StatusEntry.php: giữ loại thay đổi của một tệp và nhận biết tệp đã được chọn hay đang xung đột.
 * - backend/src/Git/WorkingTree/StatusResult.php: gom trạng thái nhánh và các nhóm tệp thay đổi cho giao diện.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 */


declare(strict_types=1);

namespace App\Git\WorkingTree;

use App\Git\GitRepository;


final class ReadWorkingTreeStatus
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc các tệp mới, tệp thay đổi và tệp đang có xung đột trong kho Git.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Đọc các tệp mới, tệp thay đổi và tệp đang có xung đột trong kho Git.
     * Cách làm:
     * 1. Thực thi git status với 4 cờ cố định: --porcelain=v1 (ổn định giữa các phiên bản Git), -z (tách bằng NUL), --nhánh (in dòng tiêu đề nhánh), --untracked-danh sách tệp=all (liệt kê rõ từng tệp mới trong thư mục con).
     * 2. Chuyển nội dung kết quả sang phần hỗ trợ đang dùng và đưa ra kết quả phần hỗ trợ tương ứng.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     */
    public function run(): StatusResult
    {
        $raw = $this->repository->runOrFail([
            'status',
            '--porcelain=v1',
            '-z',
            '--branch',
            '--untracked-files=all',
        ])->stdout;

        return $this->parse($raw);
    }

    /**
     * Làm gì: Đọc kết quả Git thành các nhóm tệp đang thay đổi.
     * Cách làm:
     * 1. Tách kết quả theo dấu ngăn tệp để không nhầm tên chứa khoảng trắng.
     * 2. Đọc thông tin nhánh và phân biệt tệp mới, đã chọn, chưa chọn hoặc xung đột.
     * 3. Gom các nhóm để giao diện hiển thị.
     * Dùng đến:
     * - backend/src/Git/WorkingTree/StatusEntry.php: giữ loại thay đổi của một tệp và nhận biết tệp đã được chọn hay đang xung đột.
     * - backend/src/Git/WorkingTree/StatusResult.php: gom trạng thái nhánh và các nhóm tệp thay đổi cho giao diện.
     */
    private function parse(string $raw): StatusResult
    {
        // Cắt thành từng mục; bỏ mục rỗng cuối cùng (do kết quả kết thúc bằng NUL).
        $tokens = explode("\0", $raw);
        if ($tokens !== [] && end($tokens) === '') {
            array_pop($tokens);
        }

        $branch = null;
        $upstream = null;
        $ahead = 0;
        $behind = 0;
        $entries = [];

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (str_starts_with($token, '## ')) {
                [$branch, $upstream, $ahead, $behind] = $this->parseBranchHeader(substr($token, 3));

                continue;
            }

            // Mục quá ngắn (không đủ "XY tên") thì bỏ qua.
            if (strlen($token) < 4) {
                continue;
            }

            // Ký tự 1 = tình trạng đã add, ký tự 2 = tình trạng chưa add, từ ký tự 4 trở đi = tên file.
            $index = $token[0];
            $worktree = $token[1];
            $path = substr($token, 3);
            $oldPath = null;

            // Với rename/copy, output -z là: XY path-mới\0path-cũ\0.
            if (in_array($index, ['R', 'C'], true) || in_array($worktree, ['R', 'C'], true)) {
                if ($i + 1 < $count) {
                    $oldPath = $tokens[++$i];
                }
            }

            $entries[] = new StatusEntry($index, $worktree, $path, $oldPath);
        }

        return new StatusResult($branch, $upstream, $ahead, $behind, $entries);
    }

    /**
     * Làm gì: Đọc dòng mô tả nhánh trong kết quả Git.
     * Cách làm:
     * 1. Nhận biết nhánh hiện tại và nhánh đang theo dõi.
     * 2. Lấy số bản lưu đi trước hoặc đi sau để báo tình trạng đồng bộ.
     *
     * @return array{0: ?string, 1: ?string, 2: int, 3: int}
     */
    private function parseBranchHeader(string $info): array
    {
        $ahead = 0;
        $behind = 0;

        // Repo mới tạo chưa có commit nào: trích tên nhánh dự kiến sau chữ "on ".
        if (preg_match('/^(?:No commits yet|Initial commit) on (.+)$/', $info, $m) === 1) {
            return [$m[1], null, 0, 0];
        }
        // Đang đứng trực tiếp trên một commit rời rạc (detached HEAD), không thuộc nhánh nào.
        if ($info === 'HEAD (no branch)') {
            return [null, null, 0, 0];
        }

        // Trích phần thống kê "[ahead X, behind Y]" ở cuối dòng tiêu đề nếu có.
        if (preg_match('/^(.*) \[([^\]]*)\]$/', $info, $m) === 1) {
            $info = $m[1];
            if (preg_match('/ahead (\d+)/', $m[2], $n) === 1) {
                $ahead = (int) $n[1];
            }
            if (preg_match('/behind (\d+)/', $m[2], $n) === 1) {
                $behind = (int) $n[1];
            }
        }

        // Tên nhánh không thể chứa "..", nên "..." chỉ có thể là dấu phân cách với upstream.
        $parts = explode('...', $info, 2);

        return [$parts[0], $parts[1] ?? null, $ahead, $behind];
    }
}
