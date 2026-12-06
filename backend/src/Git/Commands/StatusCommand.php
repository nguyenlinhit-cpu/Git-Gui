<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\Dto\StatusEntry;
use App\Git\Dto\StatusResult;
use App\Git\GitRepository;

/*
 * CHỨC NĂNG "STATUS" (`git status`): xem tình trạng hiện tại của repo.
 *
 * Cho biết: đang ở nhánh nào, file nào đã sửa, file nào đã add, file nào mới tạo, file nào xung đột...
 */
final class StatusCommand
{
    // Nhận repo cần làm việc.
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Hỏi git tình trạng repo rồi sắp xếp lại thành StatusResult.
     *
     * Các tùy chọn gửi cho git:
     *   --porcelain=v1        : in theo định dạng cố định dành cho máy đọc (không đổi giữa các phiên bản git).
     *   -z                    : ngăn cách các mục bằng ký tự NUL, để tên file chứa dấu cách/xuống dòng vẫn đọc đúng.
     *   --branch              : in thêm dòng thông tin nhánh ở đầu.
     *   --untracked-files=all : liệt kê từng file mới, kể cả trong thư mục con mới.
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
     * Đọc kết quả git status.
     *
     * Kết quả là chuỗi các mục cách nhau bởi ký tự NUL:
     *   "## main...origin/main [ahead 1]"   <- mục đầu: thông tin nhánh (bắt đầu bằng "## ")
     *   " M src/a.php"                      <- 2 chữ tình trạng + dấu cách + tên file
     *   "?? moi.txt"
     *   "R  ten-moi.txt" "ten-cu.txt"       <- đổi tên: có thêm một mục tên cũ ngay sau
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
     * Đọc dòng thông tin nhánh, trả về: [tên nhánh, nhánh từ xa, số commit đi trước, số commit đi sau].
     *
     * Dòng này (phần sau "## ") có các dạng:
     *   main                              nhánh chưa có upstream
     *   main...origin/main [ahead 1, behind 2]
     *   No commits yet on main            repo mới, chưa có commit (git cũ: "Initial commit on main")
     *   HEAD (no branch)                  detached HEAD -> branch = null
     *
     * @return array{0: ?string, 1: ?string, 2: int, 3: int}
     */
    private function parseBranchHeader(string $info): array
    {
        $ahead = 0;
        $behind = 0;

        if (preg_match('/^(?:No commits yet|Initial commit) on (.+)$/', $info, $m) === 1) {
            return [$m[1], null, 0, 0];
        }
        if ($info === 'HEAD (no branch)') {
            return [null, null, 0, 0];
        }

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
