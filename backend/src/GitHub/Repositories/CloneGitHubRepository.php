<?php
/**
 * Làm gì: Tải kho GitHub về thư mục trên máy bằng chương trình gh.
 * Dùng đến:
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 */


declare(strict_types=1);



namespace App\GitHub\Repositories;

use App\Git\GitException;
use App\Git\GitRunner;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;


final class CloneGitHubRepository
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tải kho GitHub về thư mục trên máy bằng chương trình gh.
     */
    public function __construct(
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
        private readonly ?GitRunner $gitRunner = null,
    ) {
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
    }

    /**
     * Làm gì: Tải kho GitHub về thư mục trên máy bằng chương trình gh.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tải kho GitHub về thư mục trên máy bằng chương trình gh.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     *
     * @return array{repo: string, path: string, output: string}
     */
    public function run(string $repo, string $parentDir, ?string $folderName = null): array
    {
        $repo = self::assertRepoSlug($repo);

        if (!is_dir($parentDir)) {
            throw new GitHubException("Thư mục đích không tồn tại: {$parentDir}", 400);
        }

        // Nếu người dùng không đặt tên thư mục riêng thì lấy đúng tên repo (phần sau dấu '/').
        $defaultFolder = explode('/', $repo, 2)[1];
        $folder = trim($folderName ?? '');
        if ($folder === '') {
            $folder = $defaultFolder;
        }
        // Chặn '.', '..' và mọi ký tự ngoài tập an toàn để tránh thoát ra khỏi thư mục cha (path traversal).
        if ($folder === '.' || $folder === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $folder) !== 1) {
            throw new GitHubException('Tên thư mục đích chỉ được chứa chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        }

        $targetPath = rtrim($parentDir, "\\/") . DIRECTORY_SEPARATOR . $folder;
        if (file_exists($targetPath)) {
            throw new GitHubException("Thư mục đã tồn tại: {$targetPath}", 409);
        }

        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Bạn cần đăng nhập GitHub trước khi clone repository.', 401);
        }

        // Nhánh ưu tiên: dùng GitHub CLI (`gh repo clone`).
        if ($this->cli->isAvailable()) {
            $res = $this->cli->run(
                ['repo', 'clone', $repo, $folder],
                $parentDir,
                120,
                $token === 'gh-cli' ? null : $token,
            );
            if ($res['exitCode'] !== 0) {
                $err = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
                throw new GitHubException($err !== '' ? $err : "Không thể clone repository {$repo}.", 502);
            }

            return [
                'repo' => $repo,
                'path' => realpath($targetPath) ?: $targetPath,
                'output' => trim($res['stdout'] . "\n" . $res['stderr']),
            ];
        }

        // Nhánh dự phòng: dùng `git clone` thông thường qua GitRunner nếu máy không cài `gh`.
        if ($this->gitRunner === null) {
            throw new GitHubException('Máy chưa cài GitHub CLI (gh) và chưa có GitRunner dự phòng để clone.', 501);
        }

        try {
            $gitRes = $this->gitRunner->run(['clone', "https://github.com/{$repo}.git", $folder], $parentDir, 120);
        } catch (GitException $ex) {
            throw new GitHubException($ex->getMessage(), 502, $ex);
        }
        if (!$gitRes->isSuccess()) {
            $err = trim($gitRes->stderr !== '' ? $gitRes->stderr : $gitRes->stdout);
            throw new GitHubException($err !== '' ? $err : "Không thể clone repository {$repo}.", 502);
        }

        return [
            'repo' => $repo,
            'path' => realpath($targetPath) ?: $targetPath,
            'output' => trim($gitRes->stdout . "\n" . $gitRes->stderr),
        ];
    }

    /**
     * Làm gì: Kiểm tra và làm sạch định danh kho theo chuẩn owner/repo để ngăn thông tin đưa vào độc hại.
     * Cách làm:
     * 1. Cắt khoảng trắng và tách chuỗi theo dấu /.
     * 2. Đảm bảo có đúng 2 phần, chỉ chứa chữ/số/., _, -, không phải. hay.., và không bắt đầu bằng dấu - (tránh bị lệnh CLI hiểu nhầm là tùy chọn --flag).
     * 3. Nếu hợp lệ thì đưa ra kết quả kho; ngược lại báo lỗi 400 kèm ví dụ minh họa.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function assertRepoSlug(string $repo): string
    {
        $repo = trim($repo);
        $parts = explode('/', $repo);
        // Chặn các phần bắt đầu bằng '-' để tránh bị `gh` hoặc `git` hiểu nhầm thành tùy chọn dòng lệnh (argument injection).
        if (
            count($parts) !== 2
            || preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo) !== 1
            || in_array('.', $parts, true)
            || in_array('..', $parts, true)
            || str_starts_with($parts[0], '-')
            || str_starts_with($parts[1], '-')
        ) {
            throw new GitHubException('Tên repository phải có dạng owner/repo (vd. LoiHoRyan/Git-Gui).', 400);
        }

        return $repo;
    }
}
