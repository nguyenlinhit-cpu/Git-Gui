<?php
/**
 * Làm gì: Nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;

final class ParseSearch
{
    /**
     * Làm gì: Nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Nhận biết người dùng đang tìm tên, nhập tên chủ kho hay dán đường dẫn GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public function run(string $input): array
    {
        $value = trim($input);
        // Chặn chuỗi rỗng, quá dài hoặc chứa ký tự điều khiển không in được.
        if ($value === '' || strlen($value) > 250 || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new GitHubException('Nhập tên hoặc link GitHub hợp lệ.', 400);
        // Kiểm tra xem người dùng có dán link (http://, https://, github.com/... hoặc www.github.com/...) hay không.
        $isUrl = preg_match('~^(?:https?://|(?:www\.)?github\.com/)~i', $value) === 1;
        if ($isUrl) {
            // Bổ sung giao thức https:// tạm thời nếu người dùng gõ thiếu (ví dụ "github.com/a/b") để parse_url() phân tích chính xác.
            $url = parse_url(preg_match('~^https?://~i', $value) ? $value : 'https://' . $value);
            // Chỉ chấp nhận đúng tên miền github.com / www.github.com và từ chối mọi URL có kèm thông tin đăng nhập hoặc cổng lạ.
            if (!is_array($url) || !in_array(strtolower($url['host'] ?? ''), ['github.com', 'www.github.com'], true) || isset($url['user']) || isset($url['pass']) || isset($url['port'])) throw new GitHubException('Chỉ hỗ trợ link tài khoản hoặc repository trên github.com.', 400);
            $value = trim($url['path'] ?? '', '/');
        }
        // Nếu chuỗi có dấu '/', coi đây là dạng chỉ định trực tiếp một repository "owner/repo".
        if (str_contains($value, '/')) {
            $parts = explode('/', $value);
            if (count($parts) !== 2 || !self::login($parts[0])) throw new GitHubException('Dùng link repo hoặc owner/repo.', 400);
            // Tự động cắt bỏ đuôi ".git" nếu người dùng dán link clone (ví dụ ".../repo.git").
            $repo = preg_replace('/\.git$/i', '', $parts[1]);
            // Tên repo chỉ được chứa chữ ASCII, số, '_', '.', '-' và không được là '.' hoặc '..'.
            if (!preg_match('/\A[A-Za-z0-9_.-]+\z/', $repo) || in_array($repo, ['.', '..'], true)) throw new GitHubException('Tên repository không hợp lệ.', 400);
            return ['kind' => 'repo', 'owner' => $parts[0], 'repo' => $repo];
        }
        // Nếu là link trang cá nhân (github.com/username) hoặc người dùng gõ "@username", coi là mở thẳng tài khoản.
        if ($isUrl || str_starts_with($value, '@')) {
            $login = ltrim($value, '@');
            if (!self::login($login) || str_starts_with($value, '@@')) throw new GitHubException('Username GitHub không hợp lệ.', 400);
            return ['kind' => 'user', 'login' => $login];
        }
        // Với từ khóa tìm kiếm tự do, chỉ chấp nhận chữ cái (hỗ trợ tiếng Việt/Unicode), chữ số, '_', '.', khoảng trắng và '-'.
        if (!preg_match('/\A[\pL\pN_. -]+\z/u', $value)) throw new GitHubException('Nhập tên repo, username hoặc link GitHub hợp lệ.', 400);
        return ['kind' => 'search', 'query' => $value];
    }

    /**
     * Làm gì: Kiểm tra một chuỗi có thỏa mãn định dạng username chuẩn của GitHub hay không.
     */
    public static function login(string $value): bool
    {
        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $value) === 1;
    }
}
