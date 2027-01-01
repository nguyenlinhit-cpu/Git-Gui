<?php
/**
 * Làm gì: So sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/Push/ReadSelectedFilesPreview.php: xác định tệp có thể gửi riêng và cảnh báo phần thay đổi trùng với phía nhận.
 */


declare(strict_types=1);

namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;


final class ReadPushPreview
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để so sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
     */
    public function __construct(private readonly GitRepository $repository) {}

    /**
     * Làm gì: Xem trước phần sẽ gửi từ kho trên máy đến nhánh đích.
     * Cách làm:
     * 1. Đọc nhánh nguồn và nhánh đích, dùng tên ghi nhớ tạm riêng cho lần đọc.
     * 2. So sánh lịch sử và các tệp để nhận biết phần mới hoặc phần bị xung đột.
     * 3. Gom các mã bản lưu, tệp và cảnh báo; dọn tên ghi nhớ tạm khi xong.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/Push/ReadSelectedFilesPreview.php: xác định tệp có thể gửi riêng và cảnh báo phần thay đổi trùng với phía nhận.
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
