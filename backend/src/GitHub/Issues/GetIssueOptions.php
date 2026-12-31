<?php
/**
 * Làm gì: Lấy nhãn, người được giao và loại công việc có thể chọn trong kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class GetIssueOptions
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để lấy nhãn, người được giao và loại công việc có thể chọn trong kho GitHub.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Làm gì: Lấy nhãn, người được giao và loại công việc có thể chọn trong kho GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Lấy nhãn, người được giao và loại công việc có thể chọn trong kho GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
     * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        // Khởi tạo sẵn cấu trúc trả về cùng các cờ quyền thao tác dựa trên metadata của kho
        $result = ['labels' => [], 'assignees' => [], 'types' => [], 'labelsReady' => false, 'assigneesReady' => false,
            'statuses' => [], 'statusesSupported' => false, 'typesSupported' => false, 'warnings' => [], 'viewer' => $scope['viewer'], 'canCreate' => empty($scope['metadata']['archived']),
            'canConfigure' => $scope['canWrite'], 'canManageLabels' => $scope['canWrite']];
        foreach (['labels', 'assignees', 'types', 'statuses'] as $field) {
            try {
                // Nhãn và người phụ trách có thể phân nhiều trang nên dùng all(); types và statuses gọi trực tiếp bằng get()
                $items = in_array($field, ['types', 'statuses'], true) ? $this->repository->access->get($scope, $field === 'types' ? 'issue-types' : 'planning-statuses') : $this->repository->access->all($scope, $field);
                if (!array_is_list($items)) throw new GitHubException('Danh sách lựa chọn ' . $field . ' không hợp lệ.', 502);
                if ($field === 'labels') {
                    $result['labels'] = array_map(LabelInput::normalize(...), $items);
                    $result['labelsReady'] = true;
                } elseif ($field === 'assignees') {
                    $result['assignees'] = array_values(array_filter(array_column($items, 'login'), 'is_string'));
                    $result['assigneesReady'] = true;
                } elseif ($field === 'statuses') {
                    // Giữ đúng thứ tự 5 trạng thái chuẩn mà ứng dụng hỗ trợ và luôn cho phép 'Draft'
                    $result['statuses'] = array_values(array_intersect(['Draft', 'Backlog', 'Todo', 'In progress', 'In review'], array_merge(['Draft'], array_column($items, 'name'))));
                    $result['statusesSupported'] = true;
                } else {
                    // Chỉ giữ các loại issue hợp lệ và chưa bị tắt (is_enabled !== false)
                    $result['types'] = array_values(array_map(static fn ($item) => ['name' => $item['name'], 'description' => $item['description'] ?? ''],
                        array_filter($items, static fn ($item) => is_array($item) && is_string($item['name'] ?? null) && ($item['is_enabled'] ?? true) !== false)));
                    $result['typesSupported'] = true;
                }
            } catch (GitHubException $error) {
                // Hết phiên đăng nhập (401) phải báo ngay
                if ($error->status === 401) throw $error;
                // Không phải kho nào cũng có tính năng issue-types hoặc planning-statuses -> 404 là bình thường, bỏ qua
                if (in_array($field, ['types', 'statuses'], true) && $error->status === 404) continue;
                $result['warnings'][] = 'Không tải được ' . $field . ': ' . $error->getMessage();
            }
        }
        return $result;
    }
}
