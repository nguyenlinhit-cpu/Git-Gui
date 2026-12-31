<?php
/**
 * Làm gì: Đọc lịch sử GitHub theo trang, giữ đúng nhánh và bộ lọc đã chọn.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/History/CommitData.php: kiểm tra mã nhận diện bản lưu và gom thông tin bản lưu GitHub theo một cách thống nhất.
 */


declare(strict_types=1);


namespace App\GitHub\History;

use App\GitHub\Branches\BranchRepository;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class ListCommits
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc lịch sử GitHub theo trang, giữ đúng nhánh và bộ lọc đã chọn.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Đọc lịch sử GitHub theo trang, giữ đúng nhánh và bộ lọc đã chọn.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Đọc lịch sử GitHub theo trang, giữ đúng nhánh và bộ lọc đã chọn.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Branches/BranchRepository.php: đọc thông tin kho, kiểm tra tên nhánh và gửi các thao tác về nhánh lên GitHub.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/History/CommitData.php: kiểm tra mã nhận diện bản lưu và gom thông tin bản lưu GitHub theo một cách thống nhất.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function run(string $owner, string $repo, string $ref, string $path = '', int $page = 1, array $filters = []): array
    {
        BranchRepository::validateName($ref);
        // Kiểm tra an toàn cho số trang và đường dẫn tệp (chặn ký tự điều khiển, dấu gạch ngược, đường dẫn tuyệt đối và ../.)
        if ($page < 1 || $page > 10000 || strlen($path) > 4096 || preg_match('/[\x00-\x1f\x7f\\\\]/u', $path) !== 0
            || str_starts_with($path, '/') || array_intersect(explode('/', $path), ['.', '..'])) {
            throw new GitHubException('Đường dẫn hoặc trang lịch sử commit không hợp lệ.', 400);
        }
        $query = ['sha' => $ref, 'path' => $path, 'page' => $page, 'per_page' => 30];
        $author = $filters['author'] ?? '';
        // Kiểm tra tên tài khoản tác giả theo quy tắc username của GitHub (hỗ trợ cả tài khoản bot kết thúc bằng [bot])
        if (!is_string($author) || strlen($author) > 100 || ($author !== '' && !preg_match('/\A[a-z0-9][a-z0-9-]*(?:\[bot\])?\z/i', $author))) throw new GitHubException('Tài khoản lọc commit không hợp lệ.', 400);
        if ($author !== '') $query['author'] = $author;
        // Kiểm tra định dạng nghiêm ngặt của mốc thời gian UTC (ví dụ: 2026-01-31T12:00:00Z)
        foreach (['since', 'until'] as $field) {
            $value = $filters[$field] ?? '';
            if (!is_string($value)) throw new GitHubException('Mốc thời gian lọc commit không hợp lệ.', 400);
            if ($value === '') continue;
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));
            // Format ngược lại để chắc chắn không có ngày vô lý như 2026-02-31 bị PHP tự cộng dồn sang tháng 3
            if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $value) throw new GitHubException('Mốc thời gian lọc commit không hợp lệ.', 400);
            $query[$field] = $value;
        }
        if (isset($query['since'], $query['until']) && $query['since'] > $query['until']) throw new GitHubException('Ngày bắt đầu phải trước ngày kết thúc.', 400);
        $scope = $this->access->open($owner, $repo);
        try {
            // Ở trang 1, nếu người dùng truyền tên nhánh (không phải SHA), chốt lại SHA đỉnh nhánh để các trang sau không bị trôi
            if ($page === 1 && !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $ref)) {
                $anchor = $this->access->get($scope, 'commits/' . rawurlencode($ref) . '?per_page=1');
                $query['sha'] = CommitData::normalize($anchor)['sha'];
            }
            $items = $this->access->get($scope, 'commits?' . http_build_query($query));
        } catch (GitHubException $error) {
            // Kho mới tạo hoàn toàn trống (size = 0) sẽ bị GitHub báo lỗi "Git Repository is empty" -> coi là danh sách rỗng
            if ($error->status !== 502 || !str_contains($error->getMessage(), 'Git Repository is empty') || ($scope['metadata']['size'] ?? null) !== 0) throw $error;
            return ['items' => [], 'hasNext' => false, 'ref' => $ref];
        }
        if (!array_is_list($items)) throw new GitHubException('GitHub trả về danh sách commit không hợp lệ.', 502);
        $commits = array_map(CommitData::normalize(...), $items);
        return ['items' => $commits, 'hasNext' => count($items) === 30, 'ref' => $query['sha']];
    }
}
