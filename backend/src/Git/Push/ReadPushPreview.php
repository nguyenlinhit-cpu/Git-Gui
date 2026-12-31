<?php

declare(strict_types=1);

namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Tạo "bản xem trước" trước khi thực hiện Push (`git push`) để người dùng thấy rõ
 *   mình sắp gửi những commit nào và những file nào lên nhánh đích trên remote (vd. GitHub).
 *   Ngoài ra, class còn kiểm tra xem nhánh trên remote có bị phân kỳ (`diverged` — tức
 *   là trên mạng có commit mới mà máy mình chưa kéo về) hay không, và có thể lấy dữ liệu
 *   tức thời từ mạng (`$refresh = true`) mà không làm thay đổi nhánh cục bộ.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint xem trước push `/api/push-preview`).
 *   - Được gọi lại từ `PushCommits::run()` và `PushSelectedFiles::run()` ngay trước khi
 *     đẩy thật để đảm bảo trạng thái remote chưa bị thay đổi.
 *   - Gọi tới:
 *       + `GitRepository::requireRoot()`, `GitRepository::run()`, `GitRepository::runOrFail()`.
 *       + `GitRunner::run()` để gọi `git ls-remote` và `git fetch` vào một ref tạm duy nhất.
 *       + `ReadSelectedFilesPreview::run()` khi người dùng ở chế độ chọn từng file để push (`$selection = true`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Kiểm tra đang ở thư mục gốc repo, lấy tên nhánh hiện tại (`$source`), xác thực tên nhánh đích (`$branch`)
 *      và đọc mã commit hiện tại (`$head`).
 *   2. Tìm mã commit hiện tại của nhánh đích trên remote (`$target`):
 *        - Nếu `$refresh = true`: hỏi `git ls-remote`, nếu nhánh tồn tại thì `git fetch` tạm vào
 *          một ref ngẫu nhiên `refs/git-gui/push/<random>`, lấy mã hash rồi xóa ngay ref tạm trong `finally`.
 *        - Nếu `$refresh = false`: đọc nhanh mốc đã lưu sẵn trên máy `refs/remotes/<remote>/<branch>`.
 *   3. Nếu `$selection = true`, ủy quyền cho `ReadSelectedFilesPreview` liệt kê các file có thể chọn.
 *   4. Ngược lại, liệt kê các commit và file nằm trong khoảng `$target..$head`, dùng `git merge-base --is-ancestor`
 *      kiểm tra nhánh có bị phân kỳ hay không, rồi trả về toàn bộ bản xem trước.
 * =============================================================================
 */
final class ReadPushPreview
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ xem trước Push gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang thao tác.
     *   - Đầu ra: Đối tượng `ReadPushPreview` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng cho mọi lệnh đọc trạng thái trước khi push.
     */
    public function __construct(private readonly GitRepository $repository) {}

    /**
     * Chức năng:
     *   Thu thập đầy đủ thông tin xem trước cho thao tác Push: nhánh nguồn, nhánh đích,
     *   mã commit hiện tại, mã commit đích trên remote, danh sách commit/file sắp gửi,
     *   trạng thái phân kỳ (`diverged`) và cờ cho biết có được phép push hay không (`canPush`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $url       (string): URL của kho remote đích.
     *       + $remote    (string): Tên remote trong cấu hình (vd. `'origin'`).
     *       + $branch    (string|null): Tên nhánh đích muốn đẩy lên (`null` = lấy cùng tên nhánh cục bộ hiện tại).
     *       + $refresh   (bool): `true` = kết nối mạng kiểm tra trực tiếp remote; `false` = dùng bản nhớ cục bộ.
     *       + $env       (array<string, string>): Biến môi trường bổ sung (thường chứa token xác thực mạng).
     *       + $selection (bool): `true` = chế độ xem trước chọn lọc từng file thay vì đẩy cả chuỗi commit.
     *   - Đầu ra: (array) Bản xem trước gồm `source`, `branch`, `head`, `target`, `commits`, `files`, `diverged`, `canPush`, `fresh` (và thêm `conflicts`, `latestMessage` nếu `$selection = true`).
     *   - Ngoại lệ: Ném `GitException` nếu không ở gốc repo, tên nhánh sai quy chuẩn, lỗi mạng khi hỏi remote, hoặc không kiểm tra được lịch sử.
     *
     * Gọi đến đâu:
     *   - Gọi `$repo->requireRoot()`, `git symbolic-ref`, `git check-ref-format`, `git rev-parse`.
     *   - Gọi `GitRunner::run()` với `git ls-remote` và `git fetch` (khi `$refresh = true`), và `git update-ref -d` để dọn ref tạm.
     *   - Gọi `ReadSelectedFilesPreview::run()` (khi `$selection = true`).
     *   - Gọi `git log --format=%H%x00%B%x00 -z`, `git log --name-only -z`, và `git merge-base --is-ancestor`.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc đứng ở gốc repo; đọc nhánh hiện tại (`$source`), xác thực tên nhánh đích (`$branch`) bằng `git check-ref-format`, và lấy mã `$head`.
     *   - Bước 2: Nếu `$refresh = true`, chạy `git ls-remote` xem nhánh đích có tồn tại trên mạng không; nếu có thì tạo tên ref tạm ngẫu nhiên `refs/git-gui/push/<hex>` (tránh hai lần xem trước chạy song song ghi đè nhau), `fetch` nhánh đích về đó, lấy hash `$target` rồi xóa ngay ref tạm trong `finally`. Nếu `$refresh = false`, đọc `refs/remotes/<remote>/<branch>`.
     *   - Bước 3: Nếu bật `$selection`, gộp thông tin cơ bản với kết quả từ `ReadSelectedFilesPreview::run($head, $target)` và trả về ngay.
     *   - Bước 4: Đọc danh sách commit và danh sách file đã sửa trong khoảng `$target..$head` (nếu nhánh mới chưa có `$target` thì lấy toàn bộ tới `$head`).
     *   - Bước 5: Nếu có `$target`, kiểm tra xem `$target` có phải tổ tiên của `$head` không (`merge-base --is-ancestor`); nếu không phải thì đánh dấu `$diverged = true` và đặt `canPush = !$diverged && count($commits) > 0`.
     */
    public function run(string $url, string $remote, ?string $branch = null, bool $refresh = false, array $env = [], bool $selection = false): array
    {
        $repo = $this->repository;
        $repo->requireRoot();
        // Lấy tên nhánh cục bộ hiện đang đứng (báo lỗi nếu đang ở trạng thái detached HEAD).
        $source = $repo->runOrFail(['symbolic-ref', '--quiet', '--short', 'HEAD'])->stdout;
        $source = trim($source);
        $branch ??= $source;
        // Nhờ chính Git kiểm tra tên nhánh đích có hợp lệ theo chuẩn ref của Git hay không.
        if (!$repo->run(['check-ref-format', 'refs/heads/' . $branch])->isSuccess()) {
            throw new GitException('Tên nhánh đích không hợp lệ.');
        }
        $head = trim($repo->runOrFail(['rev-parse', '--verify', 'HEAD'])->stdout);
        $target = '';
        if ($refresh) {
            // Hỏi trực tiếp máy chủ remote xem nhánh đích hiện có tồn tại không (giới hạn 60 giây).
            $result = $repo->runner->run(['ls-remote', '--heads', $url, 'refs/heads/' . $branch], $repo->path, 60, $env);
            if (!$result->isSuccess()) throw new GitException('Không đọc được nhánh trên remote. Kiểm tra kết nối và quyền truy cập.', $result->exitCode, $result->stderr);
            if (trim($result->stdout) !== '') {
                // Tạo tên ref tạm ngẫu nhiên để nhiều yêu cầu xem trước chạy đồng thời không ghi đè ảnh chụp nhánh đích của nhau.
                $ref = 'refs/git-gui/push/' . bin2hex(random_bytes(12));
                try {
                    // Tải riêng nhánh đích về ref tạm mà không tải tag và không chạm tới FETCH_HEAD.
                    $result = $repo->runner->run(['fetch', '--no-tags', '--no-write-fetch-head', $url, '+refs/heads/' . $branch . ':' . $ref], $repo->path, 60, $env);
                    if (!$result->isSuccess()) throw new GitException('Không tải được trạng thái nhánh đích.', $result->exitCode, $result->stderr);
                    $target = trim($repo->runOrFail(['rev-parse', '--verify', $ref])->stdout);
                } finally {
                    // Luôn xóa ref tạm sau khi đã đọc xong mã commit $target.
                    $removed = $repo->run(['update-ref', '-d', $ref]);
                    if (!$removed->isSuccess()) error_log('Git GUI: không dọn được ref tạm của bản xem trước (git exit ' . $removed->exitCode . ').');
                }
            }
        } else {
            // Không gọi mạng: dùng mốc remote đã được lưu gần nhất trên máy (nếu có).
            $result = $repo->run(['rev-parse', '--verify', 'refs/remotes/' . $remote . '/' . $branch]);
            if ($result->isSuccess()) $target = trim($result->stdout);
        }
        $range = $target === '' ? $head : $target . '..' . $head;
        if ($selection) {
            return ['source' => $source, 'branch' => $branch, 'head' => $head, 'target' => $target,
                'commits' => [], 'diverged' => false, 'fresh' => $refresh]
                + (new ReadSelectedFilesPreview($repo))->run($head, $target);
        }
        // Định dạng "%H\0%B\0" kết hợp cờ -z sinh thêm 1 byte NUL ngăn cách giữa các commit -> mỗi commit chiếm đúng 3 phần tử trong mảng $parts.
        $raw = $repo->runOrFail(['log', '--format=%H%x00%B%x00', '-z', $range])->stdout;
        $parts = explode("\0", $raw);
        $commits = [];
        for ($i = 0; $i + 1 < count($parts); $i += 3) {
            if ($parts[$i] !== '') $commits[] = ['hash' => $parts[$i], 'message' => trim($parts[$i + 1])];
        }
        // Lấy toàn bộ tên file xuất hiện trong các commit sắp đẩy, loại trùng lặp và sắp xếp theo bảng chữ cái.
        $files = $repo->runOrFail(['log', '--format=', '--name-only', '--no-renames', '-z', $range])->stdout;
        $paths = array_values(array_unique(array_filter(explode("\0", $files), static fn ($path) => $path !== '')));
        sort($paths);
        $diverged = false;
        if ($target !== '') {
            // exitCode 0 = $target là tổ tiên của $head (push thẳng được); exitCode 1 = nhánh đã phân kỳ; >1 = lỗi thật.
            $ancestor = $repo->run(['merge-base', '--is-ancestor', $target, $head]);
            if ($ancestor->exitCode > 1) throw new GitException('Không kiểm tra được lịch sử nhánh đích.', $ancestor->exitCode, $ancestor->stderr);
            $diverged = !$ancestor->isSuccess();
        }
        return ['source' => $source, 'branch' => $branch, 'head' => $head, 'target' => $target,
            'commits' => $commits, 'files' => $paths, 'diverged' => $diverged,
            'canPush' => !$diverged && count($commits) > 0, 'fresh' => $refresh];
    }
}
