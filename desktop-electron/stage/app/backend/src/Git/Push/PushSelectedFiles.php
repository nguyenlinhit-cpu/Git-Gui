<?php

declare(strict_types=1);
namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\Identity\ConfigureGitIdentity;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng nâng cao "Chỉ push một số file đã chọn" lên nhánh remote
 *   mà KHÔNG làm xáo trộn thư mục làm việc hay khu vực stage hiện tại trên máy.
 *   Hãy tưởng tượng bạn đã commit 10 file trên máy nhưng hiện tại chỉ muốn gửi 2 file
 *   lên GitHub trước: class này sẽ tạo một "bàn làm việc tạm" (file index tạm qua
 *   `GIT_INDEX_FILE`), đặt nguyên trạng thái hiện có trên remote làm nền, chỉ chép
 *   đúng phiên bản của 2 file bạn chọn từ `$head` lên bàn tạm đó, đóng gói thành một
 *   commit độc lập (`git commit-tree`), rồi đẩy thẳng commit đó lên remote.
 *   Nhờ vậy nếu có lỗi mạng hay từ chối quyền, repo trên máy của bạn vẫn nguyên vẹn 100%.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/push` khi người dùng chọn chế độ đẩy
 *     từng file cụ thể).
 *   - Gọi tới:
 *       + `GitRepository::requireCommit()`, `GitRepository::assertPath()`.
 *       + `ReadPushPreview::run(..., selectFiles: true)` để lấy danh sách file hợp lệ
 *         và danh sách file đang xung đột với remote.
 *       + `ConfigureGitIdentity::assertConfigured()` để đảm bảo có tên/email trước khi tạo commit.
 *       + `GitRunner::run()` với biến môi trường `GIT_INDEX_FILE` để chạy chuỗi lệnh cấp thấp:
 *         `git read-tree`, `git restore --staged`, `git write-tree`, `git mktree`,
 *         `git diff --name-only -z`, `git commit-tree`, `git push --porcelain`, `git update-ref`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Kiểm tra `$head`, `$message`, tải lại bản xem trước và xác nhận danh sách `$files`
 *      đều nằm trong tập file hợp lệ và không nằm trong danh sách file bị xung đột (`conflicts`).
 *   2. Kiểm tra danh tính Git (`user.name`, `user.email`) và tạo đường dẫn file index tạm.
 *   3. Dùng file index tạm (`GIT_INDEX_FILE`): nạp cây file hiện tại của remote (`read-tree`),
 *      chỉ áp dụng các file đã chọn từ `$head` (`restore --source=$head --staged`), rồi xuất cây mới (`write-tree`).
 *   4. Đối chiếu lại diff giữa nền remote và cây mới để chắc chắn không có file nào ngoài
 *      danh sách `$files` bị ảnh hưởng ngoài ý muốn (vd. trường hợp đổi tên file thành thư mục).
 *   5. Tạo commit mới bằng `commit-tree` (nhận `$target` làm commit cha nếu có), đẩy lên remote
 *      và cập nhật `refs/remotes/<remote>/<branch>`.
 *   6. Trong khối `finally`, luôn dọn sạch file index tạm và file `.lock` đi kèm.
 * =============================================================================
 */
final class PushSelectedFiles
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ đẩy chọn lọc từng file lên remote gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang thao tác.
     *   - Đầu ra: Đối tượng `PushSelectedFiles` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng trong toàn bộ quy trình đóng gói và push file.
     */
    public function __construct(private readonly GitRepository $repository) {}

    /**
     * Chức năng:
     *   Tạo một commit tổng hợp chỉ chứa các file được chọn trong `$files` (dựa trên nền `$target`
     *   của remote và lấy nội dung file từ `$head`), rồi đẩy trực tiếp commit đó lên nhánh `$branch`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $url     (string): URL của kho từ xa đích.
     *       + $remote  (string): Tên remote trong cấu hình cục bộ (vd. `'origin'`).
     *       + $branch  (string): Tên nhánh đích trên remote.
     *       + $head    (string): Mã hash đầy đủ của commit cục bộ chứa phiên bản file muốn gửi.
     *       + $target  (string): Mã hash hiện tại của nhánh đích trên remote (rỗng `''` nếu nhánh chưa tồn tại).
     *       + $files   (list<string>): Danh sách đường dẫn các file người dùng tích chọn để gửi.
     *       + $message (string): Lời ghi chú cho commit mới sẽ tạo trên remote.
     *       + $env     (array<string, string>): Biến môi trường bổ sung (thường chứa token xác thực).
     *   - Đầu ra: (array) Gồm `'head'` (mã commit mới vừa đẩy), `'branch'`, `'files'` (danh sách file thực tế thay đổi), và `'warning'` (nếu có).
     *   - Ngoại lệ: Ném `GitException` nếu trạng thái thay đổi, có file xung đột, thiếu danh tính Git, ảnh hưởng file ngoài ý muốn, hoặc push thất bại.
     *
     * Gọi đến đâu:
     *   - Gọi `ReadPushPreview::run()` (với tham số liệt kê file để chọn).
     *   - Gọi `ConfigureGitIdentity::assertConfigured()`.
     *   - Gọi `GitRunner::run()` với `GIT_INDEX_FILE` chạy: `git read-tree`, `git --literal-pathspecs restore`, `git write-tree`, `git commit-tree`.
     *   - Gọi `GitRepository::runOrFail()` chạy: `git mktree`, `git diff --name-only --no-renames -z`.
     *   - Gọi `GitRunner::run()` chạy `git push --porcelain` và `GitRepository::run()` chạy `git update-ref`.
     *
     * Cách hoạt động:
     *   - Bước 1: Xác minh `$head`, `$message`, gọi lại `ReadPushPreview` để chống lệch trạng thái và kiểm tra `$files` hợp lệ, không trùng `conflicts`.
     *   - Bước 2: Đảm bảo đã có `user.name`/`user.email`, tạo tên file index tạm duy nhất (và xóa file rỗng ban đầu vì Git sẽ tự tạo lại theo định dạng index chuẩn).
     *   - Bước 3: Nạp nền `$target` vào index tạm (`read-tree`), chép đè đúng `$files` từ `$head` (`restore --source=$head --staged`), rồi ghi thành đối tượng cây (`write-tree`).
     *   - Bước 4: So sánh cây mới với cây nền (`diff --name-only -z`); nếu tập file thay đổi thực tế chứa file ngoài `$files` thì dừng ngay để bảo vệ dữ liệu.
     *   - Bước 5: Tạo đối tượng commit bằng `commit-tree` (gắn `-p $target` làm cha nếu remote đã có commit) rồi đẩy lên `refs/heads/$branch` và cập nhật remote ref cục bộ.
     *   - Bước 6: Luôn xóa file index tạm và file `.lock` trong khối `finally` dù thành công hay thất bại.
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
