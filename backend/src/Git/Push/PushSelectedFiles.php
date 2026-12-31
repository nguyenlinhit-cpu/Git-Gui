<?php
/**
 * Làm gì: Gửi đúng những tệp người dùng chọn từ bản lưu trên máy lên nhánh đích.
 * Dùng đến:
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/Push/ReadPushPreview.php: so sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
 * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
 */


declare(strict_types=1);
namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\Identity\ConfigureGitIdentity;


final class PushSelectedFiles
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để gửi đúng những tệp người dùng chọn từ bản lưu trên máy lên nhánh đích.
     */
    public function __construct(private readonly GitRepository $repository) {}

    /**
     * Làm gì: Gửi riêng những tệp đã chọn lên nhánh đích.
     * Cách làm:
     * 1. Kiểm tra kho, danh sách tệp và thông tin đã chốt trong bản xem trước.
     * 2. Tạo phần thay đổi chỉ chứa những tệp được chọn, giữ lịch sử nguồn trên máy.
     * 3. Gửi sang nhánh đích khi phía nhận vẫn khớp; dọn phần làm việc tạm sau đó.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/Push/ReadPushPreview.php: so sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
     * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
     */
    public function run(string $url, string $remote, string $branch, string $head, string $target, array $files, string $message, array $env = []): array
    {
        $repo = $this->repository;
        $repo->requireCommit($head);
        GitRepository::assertPath($message, 'Nội dung commit');
        if (trim($message) === '') throw new GitException('Nội dung commit không được để trống.');
        // Tải lại bản xem trước trực tiếp từ remote kèm danh sách file có thể chọn và danh sách file xung đột.
        $preview = (new ReadPushPreview($repo))->run($url, $remote, $branch, true, $env, true);
        if ($preview['head'] !== $head || $preview['target'] !== $target) throw new GitException('Repo hoặc nhánh đích đã thay đổi. Hãy tải lại bản xem trước.');
        $files = array_values(array_unique($files));
        // Đảm bảo người dùng chọn ít nhất 1 file và mọi file chọn đều nằm trong danh sách cho phép.
        if (!$files || array_diff($files, $preview['files'])) throw new GitException('Chọn ít nhất một tệp hợp lệ trong bản xem trước.');
        // Chặn gửi đè các file mà phía remote cũng vừa có chỉnh sửa khác nhau.
        if (array_intersect($files, $preview['conflicts'])) throw new GitException('Tệp được chọn đã thay đổi trên remote. Hãy đồng bộ các tệp này trước khi gửi.');
        (new ConfigureGitIdentity($repo->runner))->assertConfigured($repo->path);
        // Tạo đường dẫn file index tạm riêng biệt để thao tác staging không đụng chạm tới .git/index thật của người dùng.
        $index = tempnam(sys_get_temp_dir(), 'git-gui-push-');
        if ($index === false) throw new GitException('Không tạo được index tạm để chọn tệp.');
        // Xóa file rỗng do tempnam tạo ra vì Git yêu cầu file index chưa tồn tại (hoặc phải đúng định dạng nhị phân của Git).
        if (!unlink($index)) throw new GitException('Không khởi tạo được index tạm.');
        $indexEnv = ['GIT_INDEX_FILE' => $index];
        // Hàm nội bộ tiện ích: chạy các lệnh Git với biến môi trường GIT_INDEX_FILE trỏ vào index tạm.
        $run = function (array $args) use ($repo, $indexEnv) {
            $result = $repo->runner->run($args, $repo->path, null, $indexEnv);
            if (!$result->isSuccess()) throw new GitException('Không tạo được commit từ các tệp đã chọn.', $result->exitCode, $result->stderr);
            return $result;
        };
        try {
            // Nạp cây thư mục hiện tại của remote làm điểm xuất phát (hoặc cây rỗng nếu nhánh mới).
            $run($target === '' ? ['read-tree', '--empty'] : ['read-tree', $target]);
            // --literal-pathspecs: coi tên file là chuỗi nguyên văn (không diễn giải ký tự đại diện như * hay ?).
            $run(['--literal-pathspecs', 'restore', '--source=' . $head, '--staged', '--', ...$files]);
            // Đóng gói trạng thái index tạm thành một mã cây (tree hash) trong kho đối tượng Git.
            $tree = trim($run(['write-tree'])->stdout);
            // Lấy cây nền để đối chiếu (nếu nhánh mới chưa có $target thì `git mktree` với stdin rỗng trả về mã cây rỗng chuẩn).
            $baseline = $target === '' ? trim($repo->runOrFail(['mktree'])->stdout) : $target;
            // Kiểm tra danh sách file thực sự thay đổi giữa cây nền và cây mới (tách bằng ký tự NUL nhờ cờ -z).
            $changed = array_values(array_filter(explode("\0", $repo->runOrFail(['diff', '--name-only', '--no-renames', '-z', $baseline, $tree, '--'])->stdout), static fn ($path) => $path !== ''));
            // Nếu việc thêm/sửa một file kéo theo file khác bị thay đổi (vd. đổi file thành thư mục cùng tên), báo lỗi ngay.
            if (!$changed || array_diff($changed, $files)) throw new GitException('Lựa chọn này ảnh hưởng đến tệp khác (có thể do đổi tệp thành thư mục). Hãy chọn đủ các tệp liên quan.');
            // Tạo đối tượng commit trỏ tới $tree (gắn $target làm commit cha nếu nhánh remote đã tồn tại).
            $args = ['commit-tree', $tree];
            if ($target !== '') array_push($args, '-p', $target);
            array_push($args, '-m', $message);
            $commit = trim($run($args)->stdout);
            // Đẩy trực tiếp commit vừa dựng lên nhánh đích của remote.
            $result = $repo->runner->run(['push', '--porcelain', $url, $commit . ':refs/heads/' . $branch], $repo->path, 120, $env);
            if (!$result->isSuccess()) throw new GitException('Chưa gửi được tệp đã chọn. Repo trên máy được giữ nguyên; hãy tải lại bản xem trước để thử lại.', $result->exitCode, trim($result->stderr . "\n" . $result->stdout));
            // Cập nhật tham chiếu remote lưu trên máy sang mã commit mới vừa gửi.
            $updated = $repo->run(['update-ref', 'refs/remotes/' . $remote . '/' . $branch, $commit]);
            return ['head' => $commit, 'branch' => $branch, 'files' => $changed,
                'warning' => $updated->isSuccess() ? null : 'Đã gửi nhưng không cập nhật được remote ref trên máy. Hãy tải lại bản xem trước.'];
        } finally {
            // Luôn dọn dẹp file index tạm và file khóa (.lock) kể cả khi có ngoại lệ xảy ra.
            foreach ([$index, $index . '.lock'] as $path) {
                if (is_file($path) && !unlink($path)) error_log('Git GUI: không xóa được index tạm sau khi chọn tệp để push.');
            }
        }
    }
}
