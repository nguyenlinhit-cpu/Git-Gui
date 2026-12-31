<?php

declare(strict_types=1);

namespace App\Git\Remote;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Quản lý thông tin kho từ xa (remote, ví dụ `origin` trỏ tới GitHub/GitLab)
 *   và thực hiện 3 thao tác đồng bộ cơ bản qua mạng:
 *     - `fetch`: tải thông tin commit mới về máy để xem, chưa gộp vào code hiện tại.
 *     - `pull` : tải về và gộp luôn vào nhánh hiện tại.
 *     - `push` : đẩy commit từ máy lên kho từ xa (có tùy chọn `-u` thiết lập nhánh theo dõi).
 *   File còn có bước kiểm tra nghiêm ngặt tên remote và tên nhánh để chống tiêm lệnh.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (các endpoint đọc thông tin remote và đồng bộ `/api/remote`, `/api/sync`).
 *   - Gọi tới `GitRepository::run()` để thực thi `git remote -v`, `git symbolic-ref --short HEAD`,
 *     và `git fetch` / `git pull` / `git push`.
 *   - Ném `GitException` khi tham số không hợp lệ hoặc lệnh đồng bộ thất bại.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. `info()`: Đọc danh sách remote kèm URL fetch/push và tên nhánh cục bộ hiện tại.
 *   2. `sync()`: Kiểm tra tên thao tác (`fetch`/`pull`/`push`), kiểm tra tên remote và tên nhánh
 *      bằng regex an toàn, chạy lệnh Git với thời gian chờ 60 giây và trả về log kết quả.
 *   3. `parseRemotes()`: Phân tích đầu ra dạng bảng của `git remote -v` thành danh sách gọn gàng.
 * =============================================================================
 */
final class SyncRemoteRepository
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ đồng bộ remote gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang mở.
     *   - Đầu ra: Đối tượng `SyncRemoteRepository` sẵn sàng gọi `info()` và `sync()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng cho các lệnh đọc và đồng bộ remote.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Đọc tên nhánh hiện đang đứng và danh sách toàn bộ các remote đã khai báo trong repo
     *   (kèm đường dẫn URL dùng để tải về `fetchUrl` và đẩy lên `pushUrl`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có tham số.
     *   - Đầu ra: (array) Gồm `'branch'` (?string: tên nhánh hiện tại hoặc `null` nếu đang detached HEAD)
     *     và `'remotes'` (list<array>: danh sách từng remote với `name`, `fetchUrl`, `pushUrl`).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->repository->run(['remote', '-v'])` và `self::parseRemotes()`.
     *   - Gọi `$this->repository->run(['symbolic-ref', '--short', 'HEAD'])`.
     *
     * Cách hoạt động:
     *   - Bước 1: Chạy `git remote -v` và phân tích danh sách remote qua `parseRemotes()`.
     *   - Bước 2: Chạy `git symbolic-ref --short HEAD` để lấy tên nhánh rút gọn (nếu lỗi hoặc rỗng thì trả `null`).
     *   - Bước 3: Trả về mảng chứa `branch` và `remotes`.
     *
     * @return array{branch: ?string, remotes: list<array{name: string, fetchUrl: string, pushUrl: string}>}
     */
    public function info(): array
    {
        $remoteResult = $this->repository->run(['remote', '-v']);
        $remotes = $remoteResult->isSuccess() ? self::parseRemotes($remoteResult->stdout) : [];

        $branchResult = $this->repository->run(['symbolic-ref', '--short', 'HEAD']);
        $branch = $branchResult->isSuccess() ? trim($branchResult->stdout) : null;
        if ($branch === '') {
            $branch = null;
        }

        return [
            'branch' => $branch,
            'remotes' => $remotes,
        ];
    }

    /**
     * Chức năng:
     *   Thực thi một thao tác đồng bộ mạng (`fetch`, `pull` hoặc `push`) với kho từ xa được chọn.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $action      (string): Thao tác cần chạy — chỉ chấp nhận `'fetch'`, `'pull'` hoặc `'push'`.
     *       + $remote      (string): Tên remote đích (mặc định `'origin'`).
     *       + $branch      (string|null): Tên nhánh muốn pull/push (null = để Git tự quyết định theo nhánh hiện tại).
     *       + $setUpstream (bool): Khi `$action === 'push'`, `true` sẽ thêm cờ `-u` để nhớ nhánh theo dõi mặc định.
     *   - Đầu ra: (array) Gồm `'action'`, `'remote'`, `'branch'` và `'output'` (toàn bộ chữ Git in ra).
     *   - Ngoại lệ: Ném `GitException` nếu action/remote/branch không hợp lệ hoặc lệnh Git thất bại.
     *
     * Gọi đến đâu:
     *   - Dùng `preg_match()`, `str_starts_with()`, `str_contains()` kiểm tra đầu vào an toàn.
     *   - Gọi `$this->repository->run($args, 60)` (giới hạn thời gian chờ 60 giây).
     *   - Ném `GitException` khi có lỗi.
     *
     * Cách hoạt động:
     *   - Bước 1: Chuẩn hóa `$action` và kiểm tra bắt buộc thuộc `['fetch', 'pull', 'push']`.
     *   - Bước 2: Kiểm tra `$remote` chỉ gồm chữ, số, `_`, `.`, `-` và kiểm tra `$branch` (nếu có) không bắt đầu bằng `-`, không chứa `..` và chỉ gồm ký tự hợp lệ.
     *   - Bước 3: Lắp ráp lệnh `git <action> [-u] <remote> [<branch>]` (riêng `fetch` không gắn tên nhánh để tải đủ cập nhật của remote).
     *   - Bước 4: Chạy lệnh với timeout 60 giây; nếu thất bại thì lấy chi tiết lỗi từ stderr/stdout ném `GitException`, ngược lại trả kết quả.
     *
     * @return array{action: string, remote: string, branch: ?string, output: string}
     */
    public function sync(
        string $action,
        string $remote = 'origin',
        ?string $branch = null,
        bool $setUpstream = false,
    ): array {
        $action = strtolower(trim($action));
        if (!in_array($action, ['fetch', 'pull', 'push'], true)) {
            throw new GitException('Thao tác đồng bộ chỉ hỗ trợ fetch, pull hoặc push.');
        }

        // Chỉ cho phép ký tự an toàn trong tên remote để tránh truyền nhầm URL tùy ý hoặc cờ lệnh.
        $remote = trim($remote);
        if (preg_match('/^[A-Za-z0-9_.-]+$/', $remote) !== 1) {
            throw new GitException('Tên remote không hợp lệ.');
        }

        $branch = $branch !== null ? trim($branch) : null;
        if ($branch === '') {
            $branch = null;
        }
        // Chặn dấu '-' ở đầu (cờ lệnh), chuỗi '..' (khoảng commit/đi ngược thư mục) và ký tự lạ trong tên nhánh.
        if ($branch !== null && (
            str_starts_with($branch, '-')
            || str_contains($branch, '..')
            || preg_match('/^[A-Za-z0-9_.\/-]+$/', $branch) !== 1
        )) {
            throw new GitException('Tên nhánh không hợp lệ.');
        }

        $args = [$action];
        if ($action === 'push' && $setUpstream) {
            $args[] = '-u';
        }
        $args[] = $remote;
        if ($action !== 'fetch' && $branch !== null) {
            $args[] = $branch;
        }

        $result = $this->repository->run($args, 60);
        if (!$result->isSuccess()) {
            $err = trim($result->stderr !== '' ? $result->stderr : $result->stdout);
            throw new GitException(
                $err !== '' ? $err : "Lệnh git {$action} thất bại.",
                $result->exitCode,
                $result->stderr,
            );
        }

        return [
            'action' => $action,
            'remote' => $remote,
            'branch' => $branch,
            'output' => trim($result->stdout . "\n" . $result->stderr),
        ];
    }

    /**
     * Chức năng:
     *   Phân tích chuỗi đầu ra của lệnh `git remote -v` (vốn liệt kê mỗi remote thành 2 dòng:
     *   một dòng `(fetch)` và một dòng `(push)`) rồi gom lại thành danh sách mỗi remote một mục duy nhất.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $stdout (string) - Nội dung stdout từ lệnh `git remote -v`.
     *   - Đầu ra: (list<array>) Danh sách các remote, mỗi phần tử gồm `'name'`, `'fetchUrl'`, `'pushUrl'`.
     *
     * Gọi đến đâu:
     *   - Dùng các hàm chuỗi PHP: `preg_split('/\R/', ...)`, `preg_match()`, `array_values()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Tách `$stdout` thành từng dòng theo mọi kiểu xuống dòng (`\R`).
     *   - Bước 2: Dùng regex bắt mẫu `<tên-remote> <url> (fetch|push)` ở mỗi dòng; bỏ qua các dòng không khớp.
     *   - Bước 3: Gom URL vào đúng mục `$map[$name]['fetchUrl']` hoặc `$map[$name]['pushUrl']`, sau đó trả về dạng danh sách đánh số từ 0.
     *
     * @return list<array{name: string, fetchUrl: string, pushUrl: string}>
     */
    public static function parseRemotes(string $stdout): array
    {
        $map = [];
        foreach (preg_split('/\R/', trim($stdout)) ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            // Mẫu dòng chuẩn của `git remote -v`, vd: "origin\thttps://github.com/a/b.git (fetch)".
            if (preg_match('/^([^\s]+)\s+([^\s]+)\s+\((fetch|push)\)$/', $line, $m) !== 1) {
                continue;
            }
            $name = $m[1];
            $url = $m[2];
            $type = $m[3];
            $map[$name] ??= ['name' => $name, 'fetchUrl' => '', 'pushUrl' => ''];
            if ($type === 'fetch') {
                $map[$name]['fetchUrl'] = $url;
            } else {
                $map[$name]['pushUrl'] = $url;
            }
        }

        return array_values($map);
    }
}
