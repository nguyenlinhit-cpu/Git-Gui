<?php
/**
 * Làm gì: Tạo một việc cần giải quyết trên GitHub với nội dung và các lựa chọn hợp lệ.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
final class CreateIssue
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo một việc cần giải quyết trên GitHub với nội dung và các lựa chọn hợp lệ.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Làm gì: Tạo một việc cần giải quyết trên GitHub với nội dung và các lựa chọn hợp lệ.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tạo một việc cần giải quyết trên GitHub với nội dung và các lựa chọn hợp lệ.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
     */
    public function run(string $owner, string $repo, array $input): array
    {
        $scope = $this->repository->open($owner, $repo);
        $payload = $this->repository->content($input);
        if (!isset($payload['title'])) throw new GitHubException('Nhập tiêu đề issue.', 400);
        // Nối thêm các trường phụ (labels, assignees, type...) đã được kiểm tra hợp lệ vào payload
        $payload += $this->repository->metadata($scope, $input);
        if (array_key_exists('status', $input)) {
            if (!is_string($input['status']) || !in_array($input['status'], ['Draft', 'Backlog', 'Todo', 'In progress', 'In review'], true)) {
                throw new GitHubException('Trạng thái tạo issue không hợp lệ.', 400);
            }
            if (!$scope['canWrite']) throw new GitHubException('Cần quyền ghi để chọn trạng thái issue.', 403);
            // Lấy danh sách trạng thái kế hoạch thực tế mà kho đang bật để xác nhận lựa chọn của người dùng
            $statuses = $this->repository->access->get($scope, 'planning-statuses');
            if ($input['status'] !== 'Draft' && !in_array($input['status'], array_column($statuses, 'name'), true)) {
                throw new GitHubException('Repository không hỗ trợ trạng thái đã chọn.', 400);
            }
            $payload['status'] = $input['status'];
        }
        $result = $this->repository->access->mutate($scope, 'issues', 'POST', $payload);
        return $this->repository->normalize($result['data'], $scope);
    }
}
