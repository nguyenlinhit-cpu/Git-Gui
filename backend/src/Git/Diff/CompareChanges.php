<?php
/**
 * Làm gì: Tìm phần khác nhau giữa tệp đang sửa, tệp đã chọn và các bản lưu Git.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/Diff/DiffResult.php: gom danh sách tệp và nội dung thay đổi của một lần so sánh.
 * - backend/src/Git/Diff/DiffFile.php: giữ tên tệp và loại thay đổi để dựng bảng so sánh.
 */


declare(strict_types=1);

namespace App\Git\Diff;

use App\Git\GitException;
use App\Git\GitRepository;


final class CompareChanges
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tìm phần khác nhau giữa tệp đang sửa, tệp đã chọn và các bản lưu Git.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Tìm phần khác nhau giữa tệp đang sửa, tệp đã chọn và các bản lưu Git.
     * Cách làm:
     * 1. Thống nhất cách viết mode về chữ thường và kiểm tra có nằm trong 4 mode hợp lệ không.
     * 2. Bật -c core.thông tin cần dùng=sai để tên tệp tiếng Việt không bị mã hóa kiểu \303\241.
     * 3. Chọn lệnh git show --thư mục gốc --diff-merges=first-parent (cho mode 'bản lưu') hoặc git diff (thêm --cached cho mode 'staged'), kèm bộ cờ cố định --no-color --no-ext-diff --no-textconv --unified=3.
     * 4. Chạy lệnh và đưa toàn bộ nội dung kết quả vào phần hỗ trợ đang.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     *
     * @param string      $mode Kiểu so sánh: 'worktree', 'staged', 'commit' hoặc 'commits'.
     * @param string|null $from Mốc bắt đầu (chỉ dùng khi mode = 'commits').
     * @param string|null $to   Mốc kết thúc (dùng khi mode = 'commit' hoặc 'commits').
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
            // Xác minh mã hash đúng là một commit tồn tại; --root giúp xem được cả commit đầu tiên chưa có cha.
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
     * Làm gì: Đọc kết quả so sánh Git thành từng tệp và đoạn thay đổi.
     * Cách làm:
     * 1. Tìm ranh giới bắt đầu một tệp trong kết quả so sánh.
     * 2. Gom thông tin thêm, xóa, đổi tên và phần nội dung khác nhau.
     * 3. Hoàn tất tệp cuối để không bỏ mất thay đổi ở cuối kết quả.
     * Dùng đến:
     * - backend/src/Git/Diff/DiffResult.php: gom danh sách tệp và nội dung thay đổi của một lần so sánh.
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
     * Làm gì: Hoàn tất thông tin của một tệp trong bảng so sánh.
     * Cách làm:
     * 1. Kiểm tra đã có một tệp đang được đọc hay chưa.
     * 2. Gom tên tệp, loại thay đổi và nội dung so sánh rồi thêm vào danh sách.
     * Dùng đến:
     * - backend/src/Git/Diff/DiffFile.php: giữ tên tệp và loại thay đổi để dựng bảng so sánh.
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

    /**
     * Làm gì: Bóc tách đường dẫn tệp sạch từ các dòng tiêu đề --- a/duong-dan hoặc +++ b/duong-dan của văn bản unified diff.
     * Cách làm:
     * 1. Cắt bỏ 4 ký tự đầu ("--- " hoặc "+++ ").
     * 2. Nếu phần còn lại là "/dev/null" thì đưa ra kết quả không có giá trị.
     * 3. Nếu bắt đầu bằng "a/" hoặc "b/" (tiền tố mặc định Git tự gắn) thì cắt bỏ 2 ký tự đó rồi đưa ra kết quả.
     */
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
