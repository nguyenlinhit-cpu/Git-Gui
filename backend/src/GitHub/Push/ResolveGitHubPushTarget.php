<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: ResolveGitHubPushTarget.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Đóng vai trò "người dẫn đường trước khi đẩy code (git push)" lên một kho lưu trữ GitHub.
 *    - Tự động xác định địa chỉ đích HTTPS, tên remote tương ứng trong kho Git trên máy
 *      (tái sử dụng remote có sẵn nếu đã trỏ đúng repo đó, hoặc đặt tên namespace riêng để
 *      không làm lẫn với remote gốc), và chuẩn bị biến môi trường xác thực tạm thời cho lệnh git.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Được gọi từ `App\Http\ApiController` trong 3 API:
 *      `GET /api/github/push-status`, `POST /api/github/push-preview`, `POST /api/github/push`.
 *    - Gọi tới:
 *      + `App\Git\GitRepository::runOrFail()`: chạy lệnh `git remote` và `git remote get-url`.
 *      + `GitHubSessionStore::loadToken()` & `path()`: kiểm tra phiên đăng nhập và đọc token.
 *      + `GitHubCliClient::readAuthToken()`: lấy OAuth token thực khi phiên là `gh-cli`.
 *      + `GitHubException`: báo lỗi 400 (tên repo sai) hoặc 401 (chưa đăng nhập / hết phiên).
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Kiểm tra tên tài khoản `$owner` và tên kho `$name` có hợp lệ không.
 *    - Bước 2: Kiểm tra người dùng đã đăng nhập GitHub chưa.
 *    - Bước 3: Quét toàn bộ remote hiện có trong repo local xem có remote nào đang trỏ đúng tới
 *      `owner/name` (dù bằng HTTPS hay SSH) để tái sử dụng; nếu chưa có thì dùng tên riêng `git-gui/<owner>/<name>`.
 *    - Bước 4: Nếu `$authenticate` bật (khi thật sự kết nối mạng để xem trước hoặc push),
 *      tạo biến môi trường `GIT_CONFIG_*` đính kèm header xác thực tạm thời (không ghi token vào đĩa)
 *      và vô hiệu hóa `credential.helper` để Git không tự bật cửa sổ hỏi mật khẩu.
 * ============================================================================
 */

namespace App\GitHub\Push;

use App\GitHub\GitHubException;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubCliClient;

use App\Git\GitRepository;

final class ResolveGitHubPushTarget
{
    /**
     * Chức năng: Khởi tạo dịch vụ xác định đích push GitHub với bộ lưu phiên và CLI client tùy chọn.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$store` (`GitHubSessionStore`), `$cli` (`?GitHubCliClient`, tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `ResolveGitHubPushTarget`).
     * Gọi đến đâu: Tự khởi tạo mặc định `new GitHubSessionStore()` nếu không truyền vào.
     * Cách hoạt động:
     *   - Lưu sẵn các phụ thuộc vào thuộc tính `readonly`.
     */
    public function __construct(private readonly GitHubSessionStore $store = new GitHubSessionStore(), private readonly ?GitHubCliClient $cli = null) {}

    /**
     * Chức năng: Tính toán đầy đủ thông tin đích push (URL HTTPS, tên remote theo dõi, và biến môi trường xác thực tạm thời).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$repository` (kho Git local đang mở), `$owner` (tên chủ repo GitHub), `$name` (tên repo GitHub),
     *     `$authenticate` (`true` nếu cần kèm thông tin đăng nhập để gọi mạng thật, `false` nếu chỉ đọc trạng thái local).
     *   - Đầu ra: Mảng `['url' => string, 'remote' => string, 'env' => array<string, string>]`.
     * Gọi đến đâu: `$this->store->loadToken()`, `$this->store->path()`, `$repository->runOrFail()` (`git remote`, `git remote get-url`),
     *   `GitHubCliClient::readAuthToken()`, `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Xác thực định dạng `$owner` (chữ, số, gạch ngang) và `$name` (chữ, số, `.`, `_`, `-`, không phải `.`/`..`).
     *   - Bước 2: Đảm bảo đã có phiên đăng nhập GitHub; chưa có thì ném lỗi 401.
     *   - Bước 3: Liệt kê các remote của repo local và so khớp URL push với `github.com/<owner>/<name>` (hỗ trợ cả HTTPS và SSH, không phân biệt hoa thường).
     *   - Bước 4: Nếu chưa có remote nào khớp, dùng tên remote ảo `git-gui/<owner>/<name>` để tách biệt tracking refs.
     *   - Bước 5: Nếu `$authenticate` là `true`, giải mã token thật (kể cả khi dùng `gh-cli`) và dựng bộ biến môi trường `GIT_CONFIG_*` truyền header Basic Auth chỉ trong phiên chạy lệnh Git đó.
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
        // Keep tracking refs for an unrelated destination separate from the source repository's remotes.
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
