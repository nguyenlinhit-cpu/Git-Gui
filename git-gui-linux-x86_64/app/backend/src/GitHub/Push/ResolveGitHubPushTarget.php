<?php
/**
 * Làm gì: Chọn đúng kho nhận thay đổi trên GitHub và chuẩn bị quyền gửi cần thiết.
 * Dùng đến:
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 */


declare(strict_types=1);



namespace App\GitHub\Push;

use App\GitHub\GitHubException;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubCliClient;

use App\Git\GitRepository;

final class ResolveGitHubPushTarget
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để chọn đúng kho nhận thay đổi trên GitHub và chuẩn bị quyền gửi cần thiết.
     */
    public function __construct(private readonly GitHubSessionStore $store = new GitHubSessionStore(), private readonly ?GitHubCliClient $cli = null) {}

    /**
     * Làm gì: Chọn đúng kho nhận thay đổi trên GitHub và chuẩn bị quyền gửi cần thiết.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Chọn đúng kho nhận thay đổi trên GitHub và chuẩn bị quyền gửi cần thiết.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     */
    public function run(GitRepository $repository, string $owner, string $name, bool $authenticate): array
    {
        // Chặn ký tự lạ trong owner/name để tránh lỗi URL hoặc tiêm tham số vào lệnh git.
        if (!preg_match('/\A[A-Za-z0-9-]+\z/', $owner) || !preg_match('/\A[A-Za-z0-9_.-]+\z/', $name) || in_array($name, ['.', '..'], true)) {
            throw new GitHubException('Tên tài khoản hoặc repository không hợp lệ.', 400);
        }
        $token = $this->store->loadToken();
        if ($token === null) throw new GitHubException('Hãy đăng nhập GitHub trước khi push.', 401);
        $remote = null;
        // Duyệt từng remote trong repo local để tìm xem đã có remote nào trỏ đúng đích GitHub này chưa.
        foreach (explode("\n", trim($repository->runOrFail(['remote'])->stdout)) as $candidate) {
            if ($candidate === '') continue;
            $urls = $repository->runOrFail(['remote', 'get-url', '--push', '--all', $candidate]);
            $url = trim($urls->stdout);
            // Khớp cả 3 định dạng URL phổ biến của GitHub: https://..., git@github.com:..., ssh://git@github.com/... (có hoặc không có đuôi .git).
            if (preg_match('~\A(?:https://github\.com/|git@github\.com:|ssh://git@github\.com/)([^/]+)/([^/]+?)(?:\.git)?\z~i', $url, $match)
                && strcasecmp($match[1], $owner) === 0 && strcasecmp($match[2], $name) === 0) {
                $remote = $candidate;
                break;
            }
        }
        // Ghi nhớ nhánh của nơi nhận riêng để không lẫn với các kho mà nguồn đang kết nối.
        $remote ??= 'git-gui/' . strtolower($owner . '/' . $name);
        $env = [];
        if ($authenticate) {
            if ($token === 'gh-cli') $token = ($this->cli ?? new GitHubCliClient(null, dirname($this->store->path())))->readAuthToken();
            if (!$token) throw new GitHubException('Không đọc được phiên GitHub. Hãy đăng nhập lại.', 401);
            // PHP drops empty env values; quote the empty helper inside a nonempty config string.
            // Truyền token qua GIT_CONFIG_* trong RAM thay vì ghi vào .git/config và tắt credential.helper để không bật popup hỏi mật khẩu.
            $env = ['GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'http.https://github.com/.extraHeader',
                'GIT_CONFIG_VALUE_0' => 'AUTHORIZATION: basic ' . base64_encode('x-access-token:' . $token),
                'GIT_CONFIG_PARAMETERS' => "'credential.helper='"];
        }
        return ['url' => "https://github.com/{$owner}/{$name}.git", 'remote' => $remote, 'env' => $env];
    }
}
