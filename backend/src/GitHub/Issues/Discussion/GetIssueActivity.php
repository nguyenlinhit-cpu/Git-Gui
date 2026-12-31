<?php
/**
 * Làm gì: Đọc các bình luận và sự kiện của một việc cần giải quyết theo từng trang.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Issues\Discussion;

use App\GitHub\GitHubException;
use App\GitHub\Issues\IssueRepository;

final class GetIssueActivity
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc các bình luận và sự kiện của một việc cần giải quyết theo từng trang.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Làm gì: Đọc các bình luận và sự kiện của một việc cần giải quyết theo từng trang.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Đọc các bình luận và sự kiện của một việc cần giải quyết theo từng trang.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
     */
    public function run(string $owner, string $repo, int $number, int $page = 1): array
    {
        if ($page < 1 || $page > 10000) throw new GitHubException('Trang lịch sử issue không hợp lệ.', 400);
        $scope = $this->repository->open($owner, $repo);
        // Gọi read() trước để chắc chắn số này tồn tại và đúng là Issue (không phải Pull Request)
        $this->repository->read($scope, $number);
        $items = $this->repository->access->get($scope, 'issues/' . $number . '/timeline?per_page=50&page=' . $page);
        if (!array_is_list($items)) throw new GitHubException('GitHub trả về lịch sử issue không hợp lệ.', 502);
        $events = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['event'] ?? null)) throw new GitHubException('GitHub trả về sự kiện issue không hợp lệ.', 502);
            // GitHub đặt thông tin người viết bình luận trong 'user', còn người thực hiện sự kiện khác trong 'actor'
            $user = $item['event'] === 'commented' ? ($item['user'] ?? []) : ($item['actor'] ?? []);
            // Đóng gói mọi loại sự kiện (commented, labeled, assigned, renamed, cross-referenced...) về cùng một khuôn mẫu
            $events[] = ['event' => $item['event'], 'author' => is_string($user['login'] ?? null) ? $user['login'] : '',
                'createdAt' => is_string($item['created_at'] ?? null) ? $item['created_at'] : '',
                'body' => $item['event'] === 'commented' && is_string($item['body'] ?? null) ? $item['body'] : '',
                'url' => is_string($item['html_url'] ?? null) ? $item['html_url'] : '',
                'assignee' => is_string($item['assignee']['login'] ?? null) ? $item['assignee']['login'] : '',
                'label' => is_string($item['label']['name'] ?? null) ? $item['label']['name'] : '',
                'title' => is_string($item['rename']['to'] ?? null) ? $item['rename']['to'] : '',
                'sourceTitle' => is_string($item['source']['issue']['title'] ?? null) ? $item['source']['issue']['title'] : '',
                'sourceUrl' => is_string($item['source']['issue']['html_url'] ?? null) ? $item['source']['issue']['html_url'] : ''];
        }
        return ['items' => $events, 'page' => $page, 'hasNext' => count($items) === 50];
    }
}
