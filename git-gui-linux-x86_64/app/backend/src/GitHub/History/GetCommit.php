<?php
/**
 * Làm gì: Đọc nội dung, tệp thay đổi và thông tin chi tiết của một bản lưu GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/History/CommitData.php: kiểm tra mã nhận diện bản lưu và gom thông tin bản lưu GitHub theo một cách thống nhất.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetCommit
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc nội dung, tệp thay đổi và thông tin chi tiết của một bản lưu GitHub.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Đọc nội dung, tệp thay đổi và thông tin chi tiết của một bản lưu GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Đọc nội dung, tệp thay đổi và thông tin chi tiết của một bản lưu GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/History/CommitData.php: kiểm tra mã nhận diện bản lưu và gom thông tin bản lưu GitHub theo một cách thống nhất.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function run(string $owner, string $repo, string $sha, int $page = 1): array
    {
        CommitData::sha($sha);
        // GitHub giới hạn tối đa 3.000 tệp mỗi commit (30 trang x 100 tệp/trang)
        if ($page < 1 || $page > 30) throw new GitHubException('Trang tệp commit không hợp lệ.', 400);
        $scope = $this->access->open($owner, $repo);
        $data = $this->access->get($scope, 'commits/' . $sha . '?per_page=100&page=' . $page);
        $commit = CommitData::normalize($data);
        // Đối chiếu SHA trả về khớp đúng với SHA yêu cầu (không phân biệt hoa/thường) và phải có danh sách files
        if (strcasecmp($commit['sha'], $sha) !== 0 || !is_array($data['files'] ?? null) || !array_is_list($data['files'])) throw new GitHubException('GitHub trả về chi tiết commit không hợp lệ.', 502);
        $files = [];
        foreach ($data['files'] as $file) {
            if (!is_string($file['filename'] ?? null) || !is_string($file['status'] ?? null)) throw new GitHubException('GitHub trả về tệp commit thiếu đường dẫn hoặc trạng thái.', 502);
            // Chuẩn hóa đường dẫn cũ/mới: tệp đổi tên lấy previous_filename làm oldPath, tệp bị xóa có newPath = null
            $files[] = ['path' => $file['filename'], 'oldPath' => is_string($file['previous_filename'] ?? null) ? $file['previous_filename'] : $file['filename'],
                'newPath' => $file['status'] === 'removed' ? null : $file['filename'], 'status' => $file['status'],
                'additions' => (int) ($file['additions'] ?? 0), 'deletions' => (int) ($file['deletions'] ?? 0),
                'patch' => is_string($file['patch'] ?? null) ? $file['patch'] : null];
        }
        $parents = null;
        // Nếu GitHub gửi kèm danh sách commit cha, xác thực từng SHA cha phải đúng chuẩn 40/64 ký tự hexa
        if (array_key_exists('parents', $data)) {
            if (!is_array($data['parents']) || !array_is_list($data['parents'])) throw new GitHubException('GitHub trả về danh sách parent không hợp lệ.', 502);
            $parents = [];
            foreach ($data['parents'] as $parent) {
                if (!is_string($parent['sha'] ?? null) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $parent['sha'])) throw new GitHubException('GitHub trả về parent thiếu SHA hợp lệ.', 502);
                $parents[] = $parent['sha'];
            }
        }
        $stats = null;
        // Nếu có mục thống kê dòng code, đảm bảo additions/deletions/total đều là số nguyên không âm
        if (array_key_exists('stats', $data)) {
            foreach (['additions', 'deletions', 'total'] as $field) if (!is_int($data['stats'][$field] ?? null) || $data['stats'][$field] < 0) throw new GitHubException('GitHub trả về thống kê commit không hợp lệ.', 502);
            $stats = array_intersect_key($data['stats'], array_flip(['additions', 'deletions', 'total']));
        }
        // hasNext = true khi trang hiện tại đủ 100 tệp và chưa tới trang 30; limited = true khi chạm trần 30 trang
        return ['commit' => $commit, 'parents' => $parents, 'stats' => $stats, 'files' => $files, 'hasNext' => count($files) === 100 && $page < 30, 'limited' => count($files) === 100 && $page === 30];
    }
}
