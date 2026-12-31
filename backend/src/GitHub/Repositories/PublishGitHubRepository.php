<?php
/**
 * Làm gì: Tạo kho GitHub từ kho trên máy, nối hai kho và gửi bản lưu nếu được yêu cầu.
 * Dùng đến:
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 */


declare(strict_types=1);



namespace App\GitHub\Repositories;

use App\Git\GitException;
use App\Git\GitRepository;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;


final class PublishGitHubRepository
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;
    private readonly GitHubApiClient $api;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo kho GitHub từ kho trên máy, nối hai kho và gửi bản lưu nếu được yêu cầu.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
     * Dùng đến:
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     */
    public function __construct(
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
        ?GitHubApiClient $api = null,
    ) {
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
        $this->api = $api ?? new GitHubApiClient();
    }

    /**
     * Làm gì: Tạo kho GitHub từ kho trên máy, nối hai kho và gửi bản lưu nếu được yêu cầu.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tạo kho GitHub từ kho trên máy, nối hai kho và gửi bản lưu nếu được yêu cầu.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     *
     * @return array{name: string, visibility: string, url: ?string, output: string}
     */
    public function run(GitRepository $repository, string $name, string $visibility = 'private', bool $push = true): array
    {
        $name = self::assertRepoName($name);
        $vis = strtolower(trim($visibility));
        if (!in_array($vis, ['public', 'private'], true)) {
            throw new GitHubException('Chế độ hiển thị chỉ hỗ trợ public hoặc private.', 400);
        }

        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Bạn cần đăng nhập GitHub trước khi tạo repository.', 401);
        }

        // Nhánh ưu tiên: dùng GitHub CLI để tạo kho, gắn remote origin và đẩy code trong 1 lệnh duy nhất.
        if ($this->cli->isAvailable()) {
            $args = ['repo', 'create', $name, '--source=.', '--remote=origin', '--' . $vis];
            if ($push) {
                $args[] = '--push';
            }
            $res = $this->cli->run($args, $repository->path, 60, $token === 'gh-cli' ? null : $token);
            if ($res['exitCode'] !== 0) {
                $err = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
                throw new GitHubException($err !== '' ? $err : "Không tạo được repository {$name} trên GitHub.", 502);
            }

            $output = trim($res['stdout'] . "\n" . $res['stderr']);
            // Tìm liên kết https://github.com/... trong văn bản log của `gh` để trả về cho giao diện.
            $url = preg_match('#https://github\.com/\S+#', $output, $m) === 1 ? $m[0] : null;

            return [
                'name' => $name,
                'visibility' => $vis,
                'url' => $url,
                'output' => $output,
            ];
        }

        if ($token === 'gh-cli') {
            throw new GitHubException('Không tìm thấy GitHub CLI (gh) để thực hiện tạo repository.', 501);
        }

        // Nhánh dự phòng: gọi REST API tạo kho mới, rồi tự chạy git remote add & git push.
        $repoOnly = str_contains($name, '/') ? explode('/', $name, 2)[1] : $name;
        $created = $this->api->createRepository($token, [
            'name' => $repoOnly,
            'private' => $vis === 'private',
        ]);
        $cloneUrl = is_string($created['clone_url'] ?? null) ? $created['clone_url'] : null;
        $htmlUrl = is_string($created['html_url'] ?? null) ? $created['html_url'] : null;

        if ($cloneUrl !== null) {
            try {
                $repository->runOrFail(['remote', 'add', 'origin', $cloneUrl]);
                if ($push) {
                    // Đọc tên nhánh hiện tại của HEAD; nếu không đọc được thì mặc định là 'main'.
                    $branchRes = $repository->run(['symbolic-ref', '--short', 'HEAD']);
                    $branch = $branchRes->isSuccess() && trim($branchRes->stdout) !== '' ? trim($branchRes->stdout) : 'main';
                    $repository->runOrFail(['push', '-u', 'origin', $branch], 60);
                }
            } catch (GitException $ex) {
                throw new GitHubException($ex->getMessage(), 502, $ex);
            }
        }

        return [
            'name' => is_string($created['full_name'] ?? null) ? $created['full_name'] : $name,
            'visibility' => $vis,
            'url' => $htmlUrl,
            'output' => $htmlUrl !== null ? "Đã tạo {$htmlUrl}" : "Đã tạo {$name}",
        ];
    }

    /**
     * Làm gì: Kiểm tra tên kho đầu vào có hợp lệ hay không (cho phép dạng ten-kho hoặc owner/ten-kho).
     * Cách làm:
     * 1. Cắt khoảng trắng và tách theo dấu /.
     * 2. Chặn chuỗi rỗng, quá 2 phần, chứa phần rỗng/./.., bắt đầu bằng - (tránh bị CLI hiểu nhầm là flag), hoặc chứa ký tự ngoài [A-Za-z0-9_.-].
     * 3. Đưa ra kết quả tên sạch nếu đạt tất cả điều kiện.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function assertRepoName(string $name): string
    {
        $name = trim($name);
        $parts = explode('/', $name);
        $hasInvalidPart = in_array('', $parts, true)
            || in_array('.', $parts, true)
            || in_array('..', $parts, true);
        // Ngăn tiêm tham số dòng lệnh (dấu '-' ở đầu) và các ký tự không hợp lệ trong tên repo GitHub.
        if (
            $name === ''
            || count($parts) > 2
            || $hasInvalidPart
            || str_starts_with($parts[0], '-')
            || (isset($parts[1]) && str_starts_with($parts[1], '-'))
            || preg_match('/^[A-Za-z0-9_.-]+(\/[A-Za-z0-9_.-]+)?$/', $name) !== 1
        ) {
            throw new GitHubException('Tên repository không hợp lệ (dùng dạng ten-repo hoặc owner/ten-repo).', 400);
        }

        return $name;
    }
}
