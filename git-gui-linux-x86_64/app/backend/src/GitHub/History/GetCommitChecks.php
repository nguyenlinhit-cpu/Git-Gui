<?php
/**
 * Làm gì: Đọc kết quả kiểm tra tự động của bản lưu GitHub và báo rõ khi thiếu quyền xem.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/History/CommitData.php: kiểm tra mã nhận diện bản lưu và gom thông tin bản lưu GitHub theo một cách thống nhất.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetCommitChecks
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc kết quả kiểm tra tự động của bản lưu GitHub và báo rõ khi thiếu quyền xem.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Đọc kết quả kiểm tra tự động của bản lưu GitHub và báo rõ khi thiếu quyền xem.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Đọc kết quả kiểm tra tự động của bản lưu GitHub và báo rõ khi thiếu quyền xem.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/History/CommitData.php: kiểm tra mã nhận diện bản lưu và gom thông tin bản lưu GitHub theo một cách thống nhất.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function run(string $owner, string $repo, string $sha): array
    {
        CommitData::sha($sha);
        $scope = $this->access->open($owner, $repo);
        $items = []; $warnings = [];
        // Duyệt cả 2 cơ chế kiểm tra của GitHub: Commit Status API (cũ) và Check Runs API (mới)
        foreach (['status' => 'statuses', 'check-runs' => 'check_runs'] as $endpoint => $field) {
            try {
                // Phân trang liên tục (mỗi trang tối đa 100 mục) đến khi nhận về ít hơn 100 mục
                for ($page = 1; ; $page++) {
                    $data = $this->access->get($scope, 'commits/' . $sha . '/' . $endpoint . '?per_page=100&page=' . $page . ($endpoint === 'check-runs' ? '&filter=latest' : ''));
                    if (!is_array($data[$field] ?? null) || !array_is_list($data[$field])) throw new GitHubException('GitHub trả về danh sách checks không hợp lệ.', 502);
                    foreach ($data[$field] as $check) {
                        $name = $check[$endpoint === 'status' ? 'context' : 'name'] ?? null;
                        if (!is_string($name) || !is_string($check[$endpoint === 'status' ? 'state' : 'status'] ?? null)) throw new GitHubException('GitHub trả về check thiếu tên hoặc trạng thái.', 502);
                        // Chuẩn hóa trạng thái riêng của từng loại API về 3 trạng thái chung: success / failure / pending
                        if ($endpoint === 'status') $state = match ($check['state']) {'success' => 'success', 'failure', 'error' => 'failure', default => 'pending'};
                        else $state = $check['status'] !== 'completed' || empty($check['conclusion']) ? 'pending'
                            : (in_array($check['conclusion'], ['success', 'neutral', 'skipped'], true) ? 'success' : 'failure');
                        $items[] = ['name' => $name, 'state' => $state];
                    }
                    // Nếu trang hiện tại có ít hơn 100 phần tử nghĩa là đã đến trang cuối cùng
                    if (count($data[$field]) < 100) break;
                }
            } catch (GitHubException $error) {
                // Lỗi 401 (hết phiên/token không hợp lệ) bắt buộc báo ngay cho người dùng đăng nhập lại
                if ($error->status === 401) throw $error;
                // Các lỗi khác (ví dụ thiếu quyền đọc check-runs) chỉ ghi cảnh báo để giữ kết quả nguồn kia
                $warnings[] = 'Không tải được ' . $endpoint . ': ' . $error->getMessage();
            }
        }
        $states = array_column($items, 'state');
        // Xác định trạng thái tổng hợp theo thứ tự ưu tiên: failure > unknown (có warning) > pending > success > none
        $state = in_array('failure', $states, true) ? 'failure' : ($warnings ? 'unknown' : (in_array('pending', $states, true) ? 'pending' : ($items ? 'success' : 'none')));
        return ['items' => $items, 'state' => $state, 'passed' => count(array_filter($states, static fn ($state) => $state === 'success')), 'total' => count($items), 'warnings' => $warnings];
    }
}
