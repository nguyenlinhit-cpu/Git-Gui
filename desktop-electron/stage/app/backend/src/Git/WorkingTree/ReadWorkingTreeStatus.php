<?php

declare(strict_types=1);

namespace App\Git\WorkingTree;

use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Status" (`git status`) — đọc toàn bộ tình trạng hiện tại
 *   của thư mục làm việc trong repo: đang đứng ở nhánh nào, có liên kết nhánh remote
 *   (upstream) nào không, đang đi trước/sau remote bao nhiêu commit (`ahead`/`behind`),
 *   và chi tiết từng file đang thay đổi (đã stage, chưa stage, file mới tạo, đổi tên,
 *   hay đang xung đột merge).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/status`) và từ `InitializeRepository::runWithAddAll()`.
 *   - Gọi tới `GitRepository::runOrFail()` để thực thi lệnh
 *     `git status --porcelain=v1 -z --branch --untracked-files=all`.
 *   - Khởi tạo và trả về `StatusResult` (bên trong chứa danh sách `StatusEntry`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Chạy `git status` ở định dạng máy đọc chuẩn (`--porcelain=v1`) kết hợp cờ `-z`
 *      (ngăn cách bằng byte NUL `\0` để không bao giờ bị lỗi với tên file chứa dấu cách
 *      hay tiếng Việt).
 *   2. Tách đầu ra thành từng token theo `\0`:
 *        - Token bắt đầu bằng `"## "` -> phân tích tên nhánh, upstream, ahead/behind.
 *        - Các token còn lại -> tách 2 ký tự trạng thái (`index`, `worktree`) và đường dẫn file
 *          (nếu là đổi tên `R` hoặc sao chép `C` thì đọc thêm token tiếp theo làm `$oldPath`).
 *   3. Đóng gói tất cả vào một đối tượng `StatusResult` gọn gàng.
 * =============================================================================
 */
final class ReadWorkingTreeStatus
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ đọc trạng thái thư mục làm việc gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang mở.
     *   - Đầu ra: Đối tượng `ReadWorkingTreeStatus` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng cho lệnh `git status`.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Chạy lệnh `git status` với định dạng chuẩn hóa dành cho máy và trả về đối tượng
     *   `StatusResult` chứa đầy đủ thông tin nhánh cùng danh sách trạng thái từng file.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (StatusResult) Tình trạng tổng thể của repo (nhánh, upstream, ahead/behind, danh sách file).
     *   - Ngoại lệ: Ném `GitException` nếu lệnh `git status` thất bại.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->repository->runOrFail(['status', '--porcelain=v1', '-z', '--branch', '--untracked-files=all'])`.
     *   - Gọi `$this->parse($raw)` để chuyển chuỗi thô thành `StatusResult`.
     *
     * Cách hoạt động:
     *   - Bước 1: Thực thi `git status` với 4 cờ cố định: `--porcelain=v1` (ổn định giữa các phiên bản Git),
     *     `-z` (tách bằng NUL), `--branch` (in dòng tiêu đề nhánh), `--untracked-files=all` (liệt kê rõ từng file mới trong thư mục con).
     *   - Bước 2: Chuyển stdout sang `$this->parse()` và trả về `StatusResult`.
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
     * Chức năng:
     *   Phân tích chuỗi đầu ra định dạng `--porcelain=v1 -z` của `git status` thành đối tượng `StatusResult`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $raw (string) - Chuỗi stdout chứa các mục ngăn cách nhau bởi ký tự NUL `"\0"`.
     *   - Đầu ra: (StatusResult) Chứa thông tin nhánh và mảng các đối tượng `StatusEntry`.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->parseBranchHeader()` khi gặp mục tiêu đề nhánh `"## ..."`.
     *   - Khởi tạo `new StatusEntry(...)` cho từng file và `new StatusResult(...)` ở cuối hàm.
     *
     * Cách hoạt động:
     *   - Bước 1: Cắt `$raw` theo `"\0"` và bỏ phần tử rỗng cuối mảng (do chuỗi luôn kết thúc bằng `"\0"`).
     *   - Bước 2: Duyệt qua từng token bằng chỉ số `$i`:
     *       + Nếu bắt đầu bằng `"## "`: bóc thông tin nhánh/upstream/ahead/behind qua `parseBranchHeader()`.
     *       + Nếu ngắn hơn 4 ký tự (không đủ dạng `"XY path"`): bỏ qua.
     *       + Lấy ký tự vị trí 0 làm `$index` (staged), vị trí 1 làm `$worktree` (unstaged), từ vị trí 3 trở đi làm `$path`.
     *       + Nếu là đổi tên (`R`) hoặc sao chép (`C`), tăng `$i` thêm 1 để đọc luôn token kế tiếp làm `$oldPath`.
     *   - Bước 3: Trả về `new StatusResult($branch, $upstream, $ahead, $behind, $entries)`.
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
     * Chức năng:
     *   Giải mã dòng tiêu đề nhánh (phần nằm sau `"## "`) để trích ra 4 thông tin:
     *   tên nhánh cục bộ, tên nhánh upstream, số commit đi trước (`ahead`) và số commit đi sau (`behind`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $info (string) - Chuỗi thông tin nhánh đã cắt bỏ `"## "`, ví dụ:
     *       + `"main"`
     *       + `"main...origin/main [ahead 1, behind 2]"`
     *       + `"No commits yet on main"` (repo mới chưa có commit)
     *       + `"HEAD (no branch)"` (detached HEAD)
     *   - Đầu ra: (array{0: ?string, 1: ?string, 2: int, 3: int}) Bộ 4 giá trị `[$branch, $upstream, $ahead, $behind]`.
     *
     * Gọi đến đâu:
     *   - Dùng `preg_match()` và `explode()` của PHP.
     *
     * Cách hoạt động:
     *   - Bước 1: Nhận diện 2 trường hợp đặc biệt: repo mới chưa có commit (`No commits yet on ...` / `Initial commit on ...`) và trạng thái detached HEAD (`HEAD (no branch)`).
     *   - Bước 2: Nếu cuối chuỗi có cụm `[...]` (ví dụ `[ahead 1, behind 2]`), dùng regex trích số `ahead` và `behind` rồi cắt cụm ngoặc vuông đi.
     *   - Bước 3: Tách phần còn lại theo `"..."` (vì tên nhánh Git không bao giờ chứa `".."`) để lấy nhánh cục bộ và nhánh upstream (nếu có).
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
