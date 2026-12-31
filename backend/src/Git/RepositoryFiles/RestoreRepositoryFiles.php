<?php

declare(strict_types=1);

namespace App\Git\RepositoryFiles;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Khôi phục phiên bản cũ" (`git restore --source=<commit>`)
 *   cho 1 file, nhiều file đã chọn, hoặc toàn bộ repo quay về đúng nội dung tại một
 *   commit cũ trong lịch sử.
 *   Vì khôi phục sẽ ghi đè trực tiếp lên file đang làm việc và khu vực stage, file này
 *   áp dụng nhiều chốt chặn an toàn rất chặt:
 *     - Chỉ khôi phục các file đang được Git theo dõi.
 *     - Bắt buộc các file sắp khôi phục không có thay đổi chưa commit/stash (tránh mất công sức).
 *     - Kiểm tra file thực sự có tồn tại trong commit đích `$hash`.
 *     - Kiểm tra từng cấp thư mục để chắc chắn Git không ghi đè nhầm file untracked/ignored
 *       hoặc đi qua symlink lạ trên ổ đĩa.
 *     - Khi khôi phục nhiều file (vd. chọn cả thư mục), truyền danh sách qua file tạm
 *       `--pathspec-from-file` để không bị lỗi vượt giới hạn độ dài dòng lệnh của Windows.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint liệt kê file theo dõi và endpoint khôi phục `/api/restore`).
 *   - Gọi tới: `GitRepository::requireRoot()`, `GitRepository::requireCommit()`,
 *     `GitRepository::assertPath()`, và `GitRepository::runOrFail()` để chạy các lệnh:
 *     `git ls-files`, `git status --porcelain -z`, `git ls-tree -rz`, `git restore --source=... --staged --worktree`.
 *   - Gọi hàm hệ thống PHP `tempnam()`, `file_put_contents()`, `unlink()`, `file_exists()`, `is_link()`, `is_dir()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. `listTrackedFiles()`: Liệt kê tất cả file đang được Git theo dõi (lọc bỏ tên file lỗi UTF-8).
 *   2. `run()`:
 *        - Bước A: Kiểm tra gốc repo, mã commit `$hash` và phạm vi (`file` / `files` / `repo`).
 *        - Bước B: Kiểm tra tất cả file cần khôi phục đều đang được theo dõi và không có sửa đổi dở dang.
 *        - Bước C: Kiểm tra file tồn tại ở commit `$hash` và không bị đường dẫn có sẵn/symlink chặn trên đĩa.
 *        - Bước D: Chạy `git restore --source=$hash --staged --worktree` (dùng file tạm pathspec khi phạm vi là `files`).
 * =============================================================================
 */
final class RestoreRepositoryFiles
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ khôi phục tệp theo commit lịch sử gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang mở.
     *   - Đầu ra: Đối tượng `RestoreRepositoryFiles` sẵn sàng gọi `listTrackedFiles()` và `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng trong các bước kiểm tra và khôi phục.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Trả về danh sách tất cả các file hiện đang được Git theo dõi (tracked) trong repo
     *   và có tên hợp lệ chuẩn UTF-8 để hiển thị cho người dùng chọn khôi phục.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (list<string>) Danh sách đường dẫn tương đối các file được theo dõi.
     *   - Ngoại lệ: Ném `GitException` nếu không đứng ở thư mục gốc repo.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->repository->requireRoot()` và `$this->trackedPaths()`.
     *   - Dùng `preg_match('//u', $path)` để lọc tên file UTF-8 hợp lệ.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra đang ở gốc repo.
     *   - Bước 2: Lấy toàn bộ đường dẫn từ `trackedPaths()`, lọc giữ lại các chuỗi UTF-8 hợp lệ và đánh lại chỉ số mảng.
     *
     * @return list<string>
     */
    public function listTrackedFiles(): array
    {
        $this->repository->requireRoot();

        return array_values(array_filter($this->trackedPaths(), static fn (string $path): bool => preg_match('//u', $path) === 1));
    }

    /**
     * Chức năng:
     *   Khôi phục nội dung (cả khu vực staged lẫn file trên đĩa worktree) của một file,
     *   nhiều file đã chọn hoặc toàn bộ repo về đúng trạng thái ở commit `$hash`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $scope (string): Phạm vi khôi phục — `'file'` (1 file), `'files'` (nhiều file), hoặc `'repo'` (toàn repo).
     *       + $hash  (string): Mã hash đầy đủ của commit đích muốn quay về.
     *       + $file  (string|null): Đường dẫn 1 file (bắt buộc khi `$scope === 'file'`).
     *       + $files (list<string>): Danh sách nhiều file (bắt buộc khi `$scope === 'files'`).
     *   - Đầu ra: Không trả về giá trị (void); các file tương ứng trong repo được khôi phục về commit `$hash`.
     *   - Ngoại lệ: Ném `GitException` nếu phạm vi sai, file không được theo dõi, đang có thay đổi chưa commit,
     *     file không tồn tại ở commit `$hash`, hoặc đường dẫn đích bị file untracked/ignored/symlink chặn.
     *
     * Gọi đến đâu:
     *   - Gọi `$repo->requireRoot()`, `$repo->requireCommit($hash)`, `GitRepository::assertPath()`, `$this->trackedPaths()`.
     *   - Gọi `$repo->runOrFail()` với các lệnh: `git status --porcelain -z`, `git ls-tree -rz --name-only`,
     *     và `git --literal-pathspecs restore --source=<hash> --staged --worktree`.
     *   - Gọi `tempnam()`, `file_put_contents()`, `unlink()` khi `$scope === 'files'`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác nhận gốc repo, commit `$hash`, và chuẩn hóa danh sách đường dẫn `$paths` theo `$scope`.
     *   - Bước 2: Với phạm vi `file`/`files`, đảm bảo mọi đường dẫn đều nằm trong danh sách file đang được Git theo dõi.
     *   - Bước 3: Chạy `git status --porcelain -z --untracked-files=no` kiểm tra nếu có bất kỳ thay đổi chưa commit/stash nào thuộc phạm vi sắp khôi phục thì chặn lại ngay.
     *   - Bước 4: Chạy `git ls-tree -rz --name-only $hash` kiểm tra các file cần khôi phục thực sự có mặt trong commit `$hash`.
     *   - Bước 5: Duyệt từng thành phần thư mục của mọi đường dẫn đích để chặn trường hợp Git vô tình ghi đè lên file untracked/ignored đang nằm sẵn hoặc đi xuyên qua symlink.
     *   - Bước 6: Chạy `git restore --source=$hash --staged --worktree`. Nếu `$scope === 'files'`, ghi danh sách file ngăn cách bởi NUL ra file tạm rồi truyền qua `--pathspec-from-file` + `--pathspec-file-nul` (tránh giới hạn độ dài dòng lệnh) và luôn xóa file tạm trong `finally`.
     *
     * @param list<string> $files
     */
    public function run(string $scope, string $hash, ?string $file = null, array $files = []): void
    {
        $repo = $this->repository;
        $repo->requireRoot();
        $repo->requireCommit($hash);
        // Xác định danh sách đường dẫn mục tiêu dựa vào phạm vi người dùng chọn.
        $paths = match ($scope) {
            'file' => [GitRepository::assertPath($file ?? '', 'Tệp')],
            'files' => array_values(array_unique($files)),
            'repo' => ['.'],
            default => throw new GitException('Phạm vi phải là một tệp, nhiều tệp hoặc toàn bộ repo.'),
        };
        if ($paths === []) {
            throw new GitException('Hãy chọn ít nhất một tệp để khôi phục.');
        }
        // Đảo khóa-giá trị để tra cứu nhanh O(1) xem một đường dẫn có đang được Git theo dõi hay không.
        $tracked = array_flip($this->trackedPaths());
        if ($scope !== 'repo' && array_diff_key(array_flip($paths), $tracked) !== []) {
            throw new GitException('Hãy chọn tệp được Git theo dõi.');
        }
        // Khi khôi phục nhiều file, gọi status không kèm pathspec rồi tự lọc trong PHP để tránh dòng lệnh quá dài.
        $pathspec = $scope === 'files' ? [] : $paths;
        $status = $repo->runOrFail(['--literal-pathspecs', 'status', '--porcelain', '-z', '--no-renames', '--untracked-files=no', '--', ...$pathspec]);
        $selected = array_flip($paths);
        foreach (explode("\0", $status->stdout) as $entry) {
            // Mỗi mục của `status --porcelain -z` có 2 ký tự trạng thái + 1 dấu cách rồi mới đến đường dẫn (từ vị trí 3).
            if ($entry !== '' && ($scope !== 'files' || isset($selected[substr($entry, 3)]))) {
                throw new GitException('Hãy commit hoặc stash thay đổi trước khi khôi phục.');
            }
        }
        // Liệt kê mọi file thực sự tồn tại bên trong commit đích $hash.
        $tree = $repo->runOrFail(['--literal-pathspecs', 'ls-tree', '-rz', '--name-only', $hash, '--', ...$pathspec]);
        $targets = explode("\0", $tree->stdout);
        array_pop($targets);
        if ($scope !== 'repo') {
            $missing = array_diff($paths, $targets);
            if ($missing !== []) {
                throw new GitException('Tệp không tồn tại ở commit này: ' . reset($missing));
            }
            $targets = $paths;
        }
        // Git có thể ghi đè cả tệp bị ignore khi khôi phục một đường dẫn cũ.
        // Kiểm tra từng cấp cha và tên file đích trên ổ đĩa để ngăn ghi đè file untracked/ignored hoặc xuyên qua symlink.
        foreach ($targets as $target) {
            $full = $repo->path;
            $parts = explode('/', $target);
            foreach ($parts as $i => $part) {
                $full .= DIRECTORY_SEPARATOR . $part;
                if ($i === count($parts) - 1) {
                    // Cấp cuối cùng (tên file): nếu không nằm trong $tracked mà đã tồn tại sẵn trên đĩa thì cấm ghi đè.
                    if (!isset($tracked[$target]) && (file_exists($full) || is_link($full))) {
                        throw new GitException("Không thể ghi đè đường dẫn có sẵn: {$target}");
                    }
                } elseif (is_link($full) || (file_exists($full) && !is_dir($full))) {
                    // Cấp thư mục trung gian: nếu là symlink hoặc là file thường chứ không phải thư mục thì đường dẫn đang bị chặn.
                    throw new GitException("Đường dẫn bị chặn: {$target}");
                }
            }
        }
        $args = ['--literal-pathspecs', 'restore', "--source={$hash}", '--staged', '--worktree'];
        if ($scope !== 'files') {
            $repo->runOrFail([...$args, '--', ...$paths]);
            return;
        }

        // Việc chọn cả một thư mục có thể tạo ra hàng nghìn file vượt giới hạn độ dài dòng lệnh của hệ điều hành -> ghi danh sách ra file tạm.
        $pathspecFile = tempnam(sys_get_temp_dir(), 'git-gui-restore-');
        if ($pathspecFile === false) {
            throw new GitException('Không tạo được danh sách tệp tạm để khôi phục.');
        }
        try {
            $contents = implode("\0", $paths) . "\0";
            if (file_put_contents($pathspecFile, $contents) !== strlen($contents)) {
                throw new GitException('Không ghi được danh sách tệp cần khôi phục.');
            }
            $repo->runOrFail([...$args, "--pathspec-from-file={$pathspecFile}", '--pathspec-file-nul']);
        } finally {
            unlink($pathspecFile);
        }
    }

    /**
     * Chức năng:
     *   Lấy toàn bộ danh sách đường dẫn các file đang được Git theo dõi (tracked) trong index hiện tại.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (list<string>) Danh sách đường dẫn tương đối của mọi file đang được theo dõi.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->repository->runOrFail(['ls-files', '-z', '--deduplicate'])`.
     *
     * Cách hoạt động:
     *   - Bước 1: Chạy `git ls-files -z --deduplicate` (tách tên file bằng byte NUL và loại trùng nếu đang có trạng thái xung đột merge).
     *   - Bước 2: Tách chuỗi theo `"\0"` và bỏ phần tử rỗng thừa ở cuối mảng bằng `array_pop()`.
     *
     * @return list<string>
     */
    private function trackedPaths(): array
    {
        $paths = explode("\0", $this->repository->runOrFail(['ls-files', '-z', '--deduplicate'])->stdout);
        array_pop($paths);

        return $paths;
    }
}
