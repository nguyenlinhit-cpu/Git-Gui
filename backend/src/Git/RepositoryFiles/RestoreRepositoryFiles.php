<?php
/**
 * Làm gì: Khôi phục một tệp, nhiều tệp hoặc cả kho về bản lưu người dùng chọn.
 * Dùng đến:
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 */


declare(strict_types=1);

namespace App\Git\RepositoryFiles;

use App\Git\GitException;
use App\Git\GitRepository;


final class RestoreRepositoryFiles
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để khôi phục một tệp, nhiều tệp hoặc cả kho về bản lưu người dùng chọn.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Đưa ra kết quả danh sách tất cả các tệp hiện đang được Git theo dõi (tracked) trong kho và có tên hợp lệ chuẩn UTF-8 để hiển thị cho người dùng chọn khôi phục.
     *
     * @return list<string>
     */
    public function listTrackedFiles(): array
    {
        $this->repository->requireRoot();

        return array_values(array_filter($this->trackedPaths(), static fn (string $path): bool => preg_match('//u', $path) === 1));
    }

    /**
     * Làm gì: Đưa tệp hoặc cả kho về nội dung của bản lưu được chọn.
     * Cách làm:
     * 1. Kiểm tra kho, bản lưu và phạm vi khôi phục.
     * 2. Xác định chính xác các tệp cần lấy lại, chặn đường dẫn không hợp lệ.
     * 3. Nhờ Git khôi phục đúng phạm vi và báo lỗi nếu thao tác không thành công.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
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
     * Làm gì: Lấy toàn bộ danh sách đường dẫn các tệp đang được Git theo dõi (tracked) trong index hiện tại.
     * Cách làm:
     * 1. Chạy git ls-danh sách tệp -z --deduplicate (tách tên tệp bằng byte NUL và loại trùng nếu đang có trạng thái xung đột merge).
     * 2. Tách chuỗi theo "\0" và bỏ phần tử rỗng thừa ở cuối mảng.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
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
