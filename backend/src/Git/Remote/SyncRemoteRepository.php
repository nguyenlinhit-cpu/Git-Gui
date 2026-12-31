<?php
/**
 * Làm gì: Đọc nơi kho Git đang kết nối và đồng bộ theo chiều người dùng chọn.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 */


declare(strict_types=1);

namespace App\Git\Remote;

use App\Git\GitException;
use App\Git\GitRepository;


final class SyncRemoteRepository
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc nơi kho Git đang kết nối và đồng bộ theo chiều người dùng chọn.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Đọc tên nhánh hiện đang đứng và danh sách toàn bộ các remote đã khai báo trong kho (kèm đường dẫn URL dùng để tải về thông tin cần dùng và đẩy lên thông tin cần dùng).
     * Cách làm:
     * 1. Chạy git remote -v và phân tích danh sách remote.
     * 2. Chạy git symbolic-nhánh hoặc bản lưu --short HEAD để lấy tên nhánh rút gọn (nếu lỗi hoặc rỗng thì trả không có giá trị).
     * 3. Đưa ra kết quả mảng chứa nhánh và remotes.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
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
     * Làm gì: Thực thi một thao tác đồng bộ mạng (fetch, pull hoặc push) với kho từ xa được chọn.
     * Cách làm:
     * 1. Thống nhất cách viết action và kiểm tra bắt buộc thuộc ['fetch', 'pull', 'push'].
     * 2. Kiểm tra remote chỉ gồm chữ, số, _,., - và kiểm tra nhánh (nếu có) không bắt đầu bằng -, không chứa.. và chỉ gồm ký tự hợp lệ.
     * 3. Lắp ráp lệnh git <action> [-u] <remote> [<nhánh>] (riêng fetch không gắn tên nhánh để tải đủ cập nhật của remote).
     * 4. Chạy lệnh với thời gian chờ tối đa 60 giây; nếu thất bại thì lấy chi tiết lỗi từ stderr/stdout ném phần hỗ trợ tương ứng, ngược lại trả kết quả.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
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
     * Làm gì: Phân tích chuỗi đầu ra của lệnh git remote -v (vốn liệt kê mỗi remote thành 2 dòng: một dòng (fetch) và một dòng (push)) rồi gom lại thành danh sách mỗi remote một mục duy nhất.
     * Cách làm:
     * 1. Tách nội dung kết quả thành từng dòng theo mọi kiểu xuống dòng (\R).
     * 2. Dùng regex bắt mẫu <tên-remote> <url> (fetch|push) ở mỗi dòng; bỏ qua các dòng không khớp.
     * 3. Gom URL vào đúng mục map[tên]['thông tin cần dùng'] hoặc map[tên]['thông tin cần dùng'], sau đó đưa ra kết quả dạng danh sách đánh số từ 0.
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
