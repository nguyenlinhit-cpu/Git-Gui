<?php
/**
 * Làm gì: Lọc và liệt kê các việc cần giải quyết trong kho GitHub.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class ListIssues
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để lọc và liệt kê các việc cần giải quyết trong kho GitHub.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Làm gì: Lọc và liệt kê các việc cần giải quyết trong kho GitHub.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Lọc và liệt kê các việc cần giải quyết trong kho GitHub.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
     * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
     */
    public function run(string $owner, string $repo, string $state = 'open', string $query = '', string $label = '', int $page = 1, array $filters = []): array
    {
        // GitHub Search API giới hạn tối đa 1.000 kết quả (30 mục/trang -> tối đa 34 trang)
        if (!in_array($state, ['open', 'closed'], true) || $page < 1 || $page > 34) throw new GitHubException('Trạng thái hoặc trang issue không hợp lệ.', 400);
        LabelInput::text($query, 256);
        if ($label !== '') LabelInput::name($label);
        $scope = $this->repository->open($owner, $repo);
        // Hàm bọc giá trị tìm kiếm trong dấu ngoặc kép và thay thế các ký tự có thể phá vỡ cú pháp GitHub Search
        $quote = static fn (string $value): string => '"' . str_replace(['"', '\\', "\n", "\r"], ' ', $value) . '"';
        $q = 'repo:' . $owner . '/' . $repo . ' is:issue';
        if (trim($query) !== '') $q .= ' ' . $quote(trim($query)) . ' in:title,body';
        if ($label !== '') $q .= ' label:' . $quote($label);
        foreach (['author', 'assignee', 'type'] as $field) {
            $value = $filters[$field] ?? '';
            if (!is_string($value)) throw new GitHubException('Bộ lọc issue không hợp lệ.', 400);
            LabelInput::text($value, 100);
            if ($value !== '') $q .= ' ' . $field . ':' . $quote($value);
        }
        $sort = $filters['sort'] ?? 'created-desc';
        if (!in_array($sort, ['created-desc', 'created-asc', 'updated-desc', 'comments-desc'], true)) throw new GitHubException('Cách sắp xếp issue không hợp lệ.', 400);
        [$sortField, $order] = explode('-', $sort);
        // Gọi Search API lần 1 lấy danh sách issue ở trạng thái hiện tại, lần 2 chỉ lấy 1 mục để biết tổng số của trạng thái còn lại
        $result = $this->repository->access->searchIssues($scope, $q . ' state:' . $state, $page, 30, $sortField, $order);
        $otherState = $state === 'open' ? 'closed' : 'open';
        $other = $this->repository->access->searchIssues($scope, $q . ' state:' . $otherState, 1, 1);
        if (!is_array($result['items'] ?? null) || !is_int($result['total_count'] ?? null) || !is_int($other['total_count'] ?? null)) {
            throw new GitHubException('GitHub trả về kết quả tìm issue không hợp lệ.', 502);
        }
        $items = [];
        foreach ($result['items'] as $issue) {
            // Bảo vệ lớp 2: bỏ qua Pull Request và xác minh issue thực sự thuộc đúng kho đang mở
            if (!is_array($issue) || isset($issue['pull_request'])) continue;
            $path = is_string($issue['repository_url'] ?? null) ? parse_url($issue['repository_url'], PHP_URL_PATH) : '';
            if (strcasecmp((string) $path, '/' . $scope['path']) !== 0) continue;
            $items[] = $this->repository->normalize($issue, $scope);
        }
        // hasNext kiểm tra so với min(1000, total_count) vì GitHub không cho lật quá kết quả thứ 1.000
        return ['items' => $items, 'total' => $result['total_count'], 'counts' => [$state => $result['total_count'], $otherState => $other['total_count']],
            'page' => $page, 'hasNext' => $page * 30 < min(1000, $result['total_count']), 'limited' => $result['total_count'] > 1000,
            'incomplete' => !empty($result['incomplete_results']), 'canCreate' => empty($scope['metadata']['archived'])];
    }
}
