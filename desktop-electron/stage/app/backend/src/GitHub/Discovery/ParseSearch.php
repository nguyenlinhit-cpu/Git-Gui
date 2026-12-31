<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này là "bộ phân tích thông minh" cho ô tìm kiếm GitHub: khi người dùng dán một đường link, gõ `owner/repo`, gõ `@username`, hoặc gõ từ khóa bất kỳ, file này sẽ nhận diện đúng ý định của người dùng thuộc loại nào (mở thẳng repo, mở thẳng tài khoản, hay tìm kiếm theo từ khóa).
 * - Đồng thời nó kiểm tra an toàn chuỗi nhập vào (chặn link tên miền lạ ngoài `github.com`, chặn ký tự điều khiển, chặn tên repo chứa `..`) để bảo vệ hệ thống trước khi gọi API.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Hàm `run()` được gọi bởi `SearchGitHub::run()` để phân loại chuỗi người dùng nhập vào ô tìm kiếm.
 * - Hàm tĩnh `login()` còn được dùng chung bởi `DiscoveryRepository::user()` và `GetProfile::run()` để xác thực định dạng username GitHub.
 * - Chỉ sử dụng các hàm phân tích chuỗi/URL chuẩn của PHP và ném `App\GitHub\GitHubException` (mã 400) khi dữ liệu nhập không hợp lệ.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Làm sạch khoảng trắng, chặn chuỗi rỗng, quá 250 ký tự hoặc chứa ký tự điều khiển ASCII.
 * 2. Nếu phát hiện là đường dẫn URL (`http://`, `https://`, hoặc `github.com/...`), chỉ chấp nhận đúng máy chủ `github.com` / `www.github.com` không kèm user/pass/port, rồi trích lấy phần đường dẫn (`path`).
 * 3. Nếu có dấu `/` -> phân tích thành dạng `owner/repo` (tự cắt đuôi `.git` nếu có) -> trả về `kind = 'repo'`.
 * 4. Nếu ban đầu là URL chỉ có 1 phần hoặc người dùng gõ `@username` -> kiểm tra username hợp lệ -> trả về `kind = 'user'`.
 * 5. Ngược lại -> kiểm tra ký tự hợp lệ cho từ khóa tìm kiếm -> trả về `kind = 'search'`.
 */
namespace App\GitHub\Discovery;
use App\GitHub\GitHubException;

final class ParseSearch
{
    /**
     * Chức năng: Phân tích chuỗi người dùng nhập vào ô tìm kiếm GitHub và phân loại thành 1 trong 3 dạng: `repo`, `user`, hoặc `search`.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$input` - chuỗi người dùng gõ hoặc dán (ví dụ: `https://github.com/laravel/laravel.git`, `octocat/hello-world`, `@octocat`, hoặc `git gui`).
     * - Đầu ra: Một trong 3 cấu trúc mảng:
     *   + `['kind' => 'repo', 'owner' => string, 'repo' => string]` nếu nhập link repo hoặc `owner/repo`.
     *   + `['kind' => 'user', 'login' => string]` nếu nhập link trang cá nhân GitHub hoặc `@username`.
     *   + `['kind' => 'search', 'query' => string]` nếu nhập từ khóa tìm kiếm tự do.
     *   + Ném `GitHubException` (400) nếu chuỗi không hợp lệ hoặc link không phải của `github.com`.
     * Gọi đến đâu: Gọi `self::login()` để kiểm tra username và ném `App\GitHub\GitHubException` khi phát hiện đầu vào sai.
     * Cách hoạt động:
     * - Bước 1: Cắt khoảng trắng hai đầu; từ chối nếu rỗng, dài quá 250 ký tự hoặc chứa ký tự điều khiển (`\x00-\x1f`, `\x7f`).
     * - Bước 2: Nhận diện xem có phải URL hay không; nếu đúng thì phân tích bằng `parse_url()`, bắt buộc host phải là `github.com` hoặc `www.github.com`, không chứa `user`/`pass`/`port` (chống URL giả mạo/SSRF), rồi lấy phần `path` bỏ `/` hai đầu.
     * - Bước 3: Nếu giá trị còn lại có chứa `/` -> tách thành 2 phần `owner` và `repo`, kiểm tra `owner` bằng `self::login()`, bỏ hậu tố `.git` (nếu có) và xác thực tên repo hợp lệ (không phải `.` hay `..`) -> trả về `kind = 'repo'`.
     * - Bước 4: Nếu là URL chỉ gồm 1 đoạn (ví dụ `github.com/octocat`) hoặc bắt đầu bằng `@` -> bỏ dấu `@` (nhưng cấm `@@`), kiểm tra username hợp lệ -> trả về `kind = 'user'`.
     * - Bước 5: Trường hợp còn lại là tìm kiếm tự do -> chỉ cho phép chữ Unicode (`\pL`), số (`\pN`), `_`, `.`, khoảng trắng và `-` -> trả về `kind = 'search'`.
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
     * Chức năng: Kiểm tra một chuỗi có thỏa mãn định dạng username chuẩn của GitHub hay không.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$value` - chuỗi cần kiểm tra.
     * - Đầu ra: `true` nếu hợp lệ, `false` nếu không hợp lệ.
     * Gọi đến đâu: Chỉ gọi hàm `preg_match()` tích hợp sẵn của PHP.
     * Cách hoạt động:
     * - Bước 1: So khớp biểu thức chính quy `\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z`: bắt đầu bằng chữ cái ASCII hoặc chữ số, theo sau 0 đến 38 ký tự gồm chữ cái ASCII, chữ số hoặc dấu gạch ngang `-` (tổng độ dài từ 1 đến 39 ký tự theo đúng giới hạn của GitHub).
     */
    public static function login(string $value): bool
    {
        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $value) === 1;
    }
}
