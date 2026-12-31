<?php
/**
 * Làm gì: Tạo kho GitHub mới với mô tả, quyền xem và các tệp mẫu được chọn.
 * Dùng đến:
 * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
 * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
 */


declare(strict_types=1);



namespace App\GitHub\Repository;

use App\GitHub\GitHubException;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;

final class CreateGitHubRepository
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo kho GitHub mới với mô tả, quyền xem và các tệp mẫu được chọn.
     */
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    /**
     * Làm gì: Tạo kho GitHub mới với mô tả, quyền xem và các tệp mẫu được chọn.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tạo kho GitHub mới với mô tả, quyền xem và các tệp mẫu được chọn.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Api/GitHubCliClient.php: dùng chương trình gh trên máy để đăng nhập và làm việc với GitHub.
     * - backend/src/GitHub/Api/GitHubApiClient.php: gửi yêu cầu đến GitHub, kiểm tra phản hồi và báo lỗi kết nối hoặc thiếu quyền.
     * - backend/src/GitHub/Auth/GitHubSessionStore.php: lưu và đọc thông tin đăng nhập GitHub trên máy với quyền truy cập hạn chế.
     */
    public function run(string $name, string $description, bool $private, bool $readme, string $gitignore, string $license, string $hash): array
    {
        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Chưa đăng nhập GitHub. Hãy đăng nhập trước khi tạo repository.', 401);
        }
        $name = trim($name);
        // Chỉ cho phép chữ ASCII, số, dấu chấm, gạch ngang, gạch dưới (1–100 ký tự) và cấm "." hoặc "..".
        if (!preg_match('/\A[A-Za-z0-9_.-]{1,100}\z/', $name) || in_array($name, ['.', '..'], true)) {
            throw new GitHubException('Tên repo phải có 1–100 ký tự, chỉ gồm chữ ASCII, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        }
        // Đếm đúng số ký tự Unicode (kể cả tiếng Việt/emoji) bằng cờ /u và /s (bao gồm xuống dòng).
        $descriptionLength = preg_match_all('/./us', $description);
        if ($descriptionLength === false || $descriptionLength > 350) {
            throw new GitHubException('Mô tả phải là văn bản UTF-8, tối đa 350 ký tự.', 400);
        }
        // Xác thực thuật toán băm Git và định dạng tên mẫu .gitignore / license để tránh dữ liệu rác.
        if (!in_array($hash, ['sha1', 'sha256'], true)
            || ($gitignore !== '' && !preg_match('/\A[A-Za-z0-9_.+ -]{1,100}\z/', $gitignore))
            || ($license !== '' && !preg_match('/\A[a-z0-9.-]{1,100}\z/', $license))) {
            throw new GitHubException('Mẫu .gitignore, license hoặc thuật toán hash không hợp lệ.', 400);
        }
        // Nếu đang dùng phiên GitHub CLI, cần trích xuất OAuth token thật để gọi trực tiếp REST API tạo repo.
        if ($token === 'gh-cli') {
            $cli = $this->cli ?? new GitHubCliClient(null, dirname($this->store->path()));
            $token = $cli->readAuthToken();
            if ($token === null) {
                throw new GitHubException('Không đọc được phiên GitHub CLI. Hãy đăng nhập lại.', 401);
            }
        }
        $payload = ['name' => $name, 'description' => trim($description), 'private' => $private,
            'auto_init' => $readme, 'hash_algorithm' => $hash];
        if ($gitignore !== '') $payload['gitignore_template'] = $gitignore;
        if ($license !== '') $payload['license_template'] = $license;
        $created = $this->client->createRepository($token, $payload);
        return ['name' => $created['name'], 'owner' => $created['owner']['login']];
    }
}
