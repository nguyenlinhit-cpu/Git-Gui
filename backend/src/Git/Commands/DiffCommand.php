<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\Dto\DiffFile;
use App\Git\Dto\DiffResult;
use App\Git\GitException;
use App\Git\GitRepository;

/*
 * CHỨC NĂNG "DIFF" (`git diff`): so sánh để xem đã thay đổi những gì.
 *
 * Có 4 kiểu so sánh:
 *   - commit   : thay đổi của một commit, kể cả commit đầu tiên.
 *   - worktree : những gì bạn đã sửa nhưng CHƯA add.
 *   - staged   : những gì ĐÃ add, sắp được commit.
 *   - commits  : khác biệt giữa hai mốc commit bất kỳ.
 * Kết quả gồm nguyên văn chữ git in ra + bảng tóm tắt từng file (thêm/xoá bao nhiêu dòng).
 */
final class DiffCommand
{
    // Nhận repo cần làm việc.
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chạy so sánh.
     *
     * @param string      $mode Kiểu so sánh: 'worktree', 'staged' hoặc 'commits'.
     * @param string|null $from Mốc bắt đầu (chỉ dùng khi mode = 'commits').
     * @param string|null $to   Mốc kết thúc (chỉ dùng khi mode = 'commits').
     * @param string|null $path Chỉ so sánh một file/thư mục này (null = tất cả).
     * @throws GitException
     */
    public function run(
        string $mode = 'worktree',
        ?string $from = null,
        ?string $to = null,
        ?string $path = null,
    ): DiffResult {
        $mode = strtolower($mode);
        if (!in_array($mode, ['worktree', 'staged', 'commit', 'commits'], true)) {
            throw new GitException('Mode diff không hợp lệ. Chọn worktree, staged, commit hoặc commits.');
        }

        // core.quotePath=false: giữ nguyên tên file có dấu tiếng Việt (mặc định git đổi thành mã kiểu "\303\241").
        // Các tùy chọn sau: không tô màu, không dùng công cụ so sánh bên ngoài/chuyển đổi file,
        // và hiện 3 dòng xung quanh mỗi chỗ thay đổi để dễ hiểu ngữ cảnh.
        $args = ['-c', 'core.quotePath=false'];
        if ($mode === 'commit') {
            $this->repository->requireCommit($to ?? '');
            array_push($args, 'show', '--format=', '--root', '--diff-merges=first-parent', '--no-notes');
        } else {
            $args[] = 'diff';
        }
        if ($mode === 'staged') {
            $args[] = '--cached';
        }
        $args = array_merge($args, [
            '--no-color',
            '--no-ext-diff',
            '--no-textconv',
            '--unified=3',
        ]);

        if ($mode === 'commit') {
            $args[] = $to;
        } elseif ($mode === 'commits') {
            if ($from === null || $to === null) {
                throw new GitException('Diff commits cần cả from và to.');
            }
            $args[] = GitRepository::assertRevision($from, 'Revision from');
            $args[] = GitRepository::assertRevision($to, 'Revision to');
        }

        $args[] = '--';
        if ($path !== null) {
            $args[] = GitRepository::assertPath($path, 'Path diff');
        }

        return $this->parse($this->repository->runOrFail($args)->stdout);
    }

    /**
     * Đọc văn bản git diff in ra để làm bảng tóm tắt từng file.
     *
     * Văn bản diff trông như sau:
     *   diff --git a/ten-file b/ten-file     <- bắt đầu một file mới
     *   --- a/ten-file                       <- tên file bản cũ (/dev/null = chưa tồn tại)
     *   +++ b/ten-file                       <- tên file bản mới (/dev/null = đã bị xoá)
     *   @@ -10,3 +10,4 @@                    <- một "đoạn" thay đổi: bản cũ từ dòng 10 (3 dòng), bản mới từ dòng 10 (4 dòng)
     *    dòng không đổi
     *   -dòng bị xoá
     *   +dòng được thêm
     *
     * Cách đọc: đi qua từng dòng, nhận dạng loại dòng theo ký tự đầu, rồi đếm/ghi lại.
     */
    private function parse(string $raw): DiffResult
    {
        $files = [];
        $current = null; // file đang đọc dở (null = chưa có)

        foreach (explode("\n", $raw) as $line) {
            // Gặp "diff --git": chốt file trước, mở file mới. Tạm lấy tên file từ chính dòng này
            // (phòng khi phía dưới không có dòng ---/+++, vd. file nhị phân hoặc chỉ đổi quyền).
            if (str_starts_with($line, 'diff --git ')) {
                $this->flush($current, $files);
                $fallback = '';
                if (preg_match('/^diff --git [^ ]+ (.+)$/', $line, $match) === 1) {
                    $fallback = $match[1];
                }
                $current = [
                    'fallback' => $fallback,
                    'old' => null,
                    'new' => null,
                    'additions' => 0,
                    'deletions' => 0,
                    'hunks' => [],
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (str_starts_with($line, '--- ')) {
                $current['old'] = self::stripPrefix($line);
                continue;
            }

            if (str_starts_with($line, '+++ ')) {
                $current['new'] = self::stripPrefix($line);
                continue;
            }

            // Dòng "@@ ... @@": ghi lại vị trí đoạn thay đổi. Nếu git không ghi số dòng thì hiểu là 1 dòng.
            if (preg_match('/^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/', $line, $match) === 1) {
                $current['hunks'][] = [
                    'header' => $line,
                    'oldStart' => (int) $match[1],
                    'oldLines' => isset($match[2]) && $match[2] !== '' ? (int) $match[2] : 1,
                    'newStart' => (int) $match[3],
                    'newLines' => isset($match[4]) && $match[4] !== '' ? (int) $match[4] : 1,
                ];
                continue;
            }

            // Dòng bắt đầu bằng '+' = dòng được thêm, '-' = dòng bị xoá. Đếm lại.
            if (str_starts_with($line, '+')) {
                $current['additions']++;
                continue;
            }

            if (str_starts_with($line, '-')) {
                $current['deletions']++;
            }
        }

        $this->flush($current, $files);

        return new DiffResult($raw, $files);
    }

    /**
     * "Chốt" file đang đọc: tạo DiffFile và thêm vào danh sách, rồi xoá để đọc file tiếp theo.
     * Tên hiển thị: ưu tiên tên mới, không có thì tên cũ (file bị xoá), không có nữa thì tên tạm.
     *
     * @param array{fallback: string, old: string|null, new: string|null, additions: int, deletions: int, hunks: list<array{header: string, oldStart: int, oldLines: int, newStart: int, newLines: int}>}|null $current
     * @param list<DiffFile> $files
     */
    private function flush(?array &$current, array &$files): void
    {
        if ($current === null) {
            return;
        }

        $path = $current['new'] ?? $current['old'] ?? $current['fallback'];
        $files[] = new DiffFile(
            $path,
            $current['old'],
            $current['new'],
            $current['additions'],
            $current['deletions'],
            $current['hunks'],
        );
        $current = null;
    }

    // Lấy tên file từ dòng "--- a/ten-file" hoặc "+++ b/ten-file":
    // bỏ 4 ký tự đầu ("--- "/"+++ ") và tiền tố "a/" hoặc "b/" git tự thêm.
    // "/dev/null" nghĩa là "không có file" -> trả về null.
    private static function stripPrefix(string $line): ?string
    {
        $path = substr($line, 4);
        if ($path === '/dev/null') {
            return null;
        }

        return str_starts_with($path, 'a/') || str_starts_with($path, 'b/')
            ? substr($path, 2)
            : $path;
    }
}
