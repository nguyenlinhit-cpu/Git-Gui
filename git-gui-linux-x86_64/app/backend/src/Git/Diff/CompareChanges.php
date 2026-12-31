<?php

declare(strict_types=1);

namespace App\Git\Diff;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Diff" (`git diff` và `git show`) — so sánh sự khác biệt
 *   từng dòng code giữa hai phiên bản để người dùng thấy rõ dòng nào vừa được thêm,
 *   dòng nào bị xóa. Hỗ trợ đầy đủ 4 chế độ so sánh:
 *     - `worktree`: những chỉnh sửa trên đĩa nhưng CHƯA stage (add).
 *     - `staged`  : những thay đổi ĐÃ stage, chuẩn bị đưa vào commit.
 *     - `commit`  : toàn bộ thay đổi của một commit đơn lẻ (kể cả commit đầu tiên).
 *     - `commits` : so sánh sự khác nhau giữa hai mốc commit/nhánh bất kỳ.
 *   Ngoài văn bản diff gốc, file còn tự động thống kê số dòng thêm/xóa và vị trí
 *   các đoạn thay đổi (hunk) cho từng file.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/diff`) khi người dùng bấm xem diff
 *     của một file hoặc một commit trên giao diện.
 *   - Gọi tới: `GitRepository::requireCommit()`, `GitRepository::assertRevision()`,
 *     `GitRepository::assertPath()`, và `GitRepository::runOrFail()` (chạy `git diff`
 *     hoặc `git show`).
 *   - Tạo và trả về `DiffResult` (chứa danh sách `DiffFile`); ném `GitException` khi tham số sai.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Kiểm tra chế độ `$mode` hợp lệ (`worktree`, `staged`, `commit`, `commits`).
 *   2. Lắp ráp lệnh `git diff` hoặc `git show` với các cờ chuẩn hóa đầu ra (không màu,
 *      giữ nguyên tên file UTF-8 tiếng Việt, hiện 3 dòng ngữ cảnh xung quanh).
 *   3. Chạy lệnh Git để lấy toàn bộ văn bản diff thô.
 *   4. Quét từng dòng văn bản diff để tách theo từng file, đọc đường dẫn cũ/mới,
 *      nhận diện từng khối `@@ ... @@`, đếm số dòng `+` / `-`, rồi gom thành `DiffResult`.
 * =============================================================================
 */
final class CompareChanges
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ so sánh thay đổi (Diff) gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang mở.
     *   - Đầu ra: Đối tượng `CompareChanges` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để thực thi các lệnh `git diff` / `git show`.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Chạy lệnh so sánh thay đổi theo một trong 4 chế độ (`worktree`, `staged`, `commit`, `commits`)
     *   và trả về kết quả gồm văn bản diff nguyên gốc kèm bảng tóm tắt từng file.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $mode (string): Chế độ so sánh (`'worktree'`, `'staged'`, `'commit'`, hoặc `'commits'`).
     *       + $from (string|null): Mốc lịch sử gốc (chỉ bắt buộc khi `$mode === 'commits'`).
     *       + $to   (string|null): Mốc đích (bắt buộc khi `$mode === 'commit'` hoặc `'commits'`).
     *       + $path (string|null): Giới hạn chỉ so sánh một file/thư mục cụ thể (null = toàn repo).
     *   - Đầu ra: (DiffResult) Kết quả diff thô và danh sách đối tượng `DiffFile`.
     *   - Ngoại lệ: Ném `GitException` nếu mode không hợp lệ, thiếu tham số from/to, hoặc lệnh Git lỗi.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->repository->requireCommit()` (khi mode = `'commit'`).
     *   - Gọi `GitRepository::assertRevision()` và `GitRepository::assertPath()`.
     *   - Gọi `$this->repository->runOrFail($args)` (chạy `git diff ...` hoặc `git show ...`).
     *   - Gọi `$this->parse()` để phân tích văn bản diff thành `DiffResult`.
     *
     * Cách hoạt động:
     *   - Bước 1: Chuẩn hóa `$mode` về chữ thường và kiểm tra có nằm trong 4 mode hợp lệ không.
     *   - Bước 2: Bật `-c core.quotePath=false` để tên file tiếng Việt không bị mã hóa kiểu `\303\241`.
     *   - Bước 3: Chọn lệnh `git show --root --diff-merges=first-parent` (cho mode `'commit'`) hoặc `git diff`
     *     (thêm `--cached` cho mode `'staged'`), kèm bộ cờ cố định `--no-color --no-ext-diff --no-textconv --unified=3`.
     *   - Bước 4: Đưa thêm tham số commit/revision và đường dẫn `$path` sau dấu phân cách `'--'`.
     *   - Bước 5: Chạy lệnh và đưa toàn bộ stdout vào `$this->parse()`.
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
     * Chức năng:
     *   Phân tích văn bản diff chuẩn (unified diff) mà Git in ra để tạo bảng tóm tắt
     *   từng file bị thay đổi (tên cũ/mới, số dòng thêm/xóa, danh sách các đoạn hunk).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $raw (string) - Toàn bộ văn bản diff thô từ stdout của Git.
     *   - Đầu ra: (DiffResult) Chứa nguyên văn `$raw` và danh sách các đối tượng `DiffFile`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->flush($current, $files)` khi kết thúc một file và bắt đầu file mới.
     *   - Gọi `self::stripPrefix($line)` để tách tên file sạch từ dòng `--- ` và `+++ `.
     *   - Tạo và trả về `new DiffResult($raw, $files)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Tách `$raw` theo ký tự xuống dòng và duyệt từng dòng.
     *   - Bước 2: Khi gặp dòng mở đầu `diff --git ...`, chốt file đang đọc trước đó, tạo mảng `$current` mới
     *     và lưu tên file dự phòng (`fallback`) cho trường hợp file nhị phân không có `---`/`+++`.
     *   - Bước 3: Gặp `--- ` hoặc `+++ ` thì trích đường dẫn bản cũ (`old`) và bản mới (`new`).
     *   - Bước 4: Gặp dòng tiêu đề đoạn `@@ -oldStart,oldLines +newStart,newLines @@` thì lưu vào mảng `hunks`.
     *   - Bước 5: Gặp dòng bắt đầu bằng `+` (tăng `additions`) hoặc `-` (tăng `deletions`).
     *   - Bước 6: Hết văn bản thì chốt nốt file cuối cùng và trả về `DiffResult`.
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
     * Chức năng:
     *   "Chốt" dữ liệu của file đang phân tích dở thành một đối tượng `DiffFile`,
     *   đưa vào danh sách `$files` rồi đặt lại `$current = null` để đọc file tiếp theo.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào (truyền tham chiếu `&`):
     *       + $current (array|null): Thông tin tích lũy của file hiện tại.
     *       + $files   (list<DiffFile>): Danh sách kết quả các file diff.
     *   - Đầu ra: Không trả về giá trị (void); thêm `DiffFile` vào `$files` và xóa `$current`.
     *
     * Gọi đến đâu:
     *   - Khởi tạo `new DiffFile(...)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu `$current === null` thì bỏ qua ngay.
     *   - Bước 2: Chọn tên hiển thị theo thứ tự ưu tiên: tên mới (`new`) -> tên cũ (`old`, khi file bị xóa) -> tên dự phòng (`fallback`).
     *   - Bước 3: Tạo `DiffFile`, đẩy vào `$files` và gán `$current = null`.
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
     * Chức năng:
     *   Bóc tách đường dẫn file sạch từ các dòng tiêu đề `--- a/duong-dan` hoặc `+++ b/duong-dan`
     *   của văn bản unified diff.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $line (string) - Một dòng bắt đầu bằng `"--- "` hoặc `"+++ "`.
     *   - Đầu ra: (string|null) Đường dẫn file sạch đã bỏ tiền tố `a/` hoặc `b/`; trả về `null`
     *     nếu là `"/dev/null"` (nghĩa là file chưa tồn tại hoặc đã bị xóa hoàn toàn).
     *
     * Gọi đến đâu:
     *   - Dùng các hàm chuỗi PHP: `substr()`, `str_starts_with()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Cắt bỏ 4 ký tự đầu (`"--- "` hoặc `"+++ "`).
     *   - Bước 2: Nếu phần còn lại là `"/dev/null"` thì trả về `null`.
     *   - Bước 3: Nếu bắt đầu bằng `"a/"` hoặc `"b/"` (tiền tố mặc định Git tự gắn) thì cắt bỏ 2 ký tự đó rồi trả về.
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
