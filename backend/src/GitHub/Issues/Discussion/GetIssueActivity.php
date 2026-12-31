<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này tải DÒNG THỜI GIAN HOẠT ĐỘNG (timeline / activity) của một Issue
 *   trên GitHub, bao gồm cả bình luận (`commented`) lẫn các sự kiện lịch sử
 *   như gắn/gỡ nhãn, gán người phụ trách, đổi tiêu đề, đóng/mở lại hay được
 *   nhắc đến từ issue/PR khác.
 * - Hiểu đơn giản: đây là phần "nhật ký thảo luận và lịch sử thay đổi" hiển thị
 *   bên dưới nội dung chính của một issue.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API lấy hoạt động/bình luận của issue.
 * - Gọi tới:
 *   + `App\GitHub\Issues\IssueRepository` (`open()`, `read()`) để kiểm tra kho
 *     và đảm bảo số issue tồn tại (và đúng là issue, không phải Pull Request).
 *   + `$this->repository->access->get($scope, 'issues/{number}/timeline?...')`
 *     để tải từng trang 50 sự kiện từ GitHub Timeline API.
 *   + `App\GitHub\GitHubException` khi số trang hoặc dữ liệu GitHub sai chuẩn.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra số trang `$page` hợp lệ (từ 1 đến 10.000).
 * 2. Mở `$scope` của kho và gọi `read()` xác nhận issue số `$number` tồn tại.
 * 3. Gọi API `issues/{number}/timeline` lấy tối đa 50 sự kiện của trang `$page`.
 * 4. Chuẩn hóa từng sự kiện về một cấu trúc thống nhất (loại sự kiện, tác giả,
 *    thời gian, nội dung bình luận, nhãn, người được gán, tiêu đề mới, nguồn liên kết).
 * 5. Trả về danh sách sự kiện kèm số trang hiện tại và cờ `hasNext`.
 * ============================================================================
 */
namespace App\GitHub\Issues\Discussion;

use App\GitHub\GitHubException;
use App\GitHub\Issues\IssueRepository;

final class GetIssueActivity
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `GetIssueActivity` với dịch vụ quản lý issue `IssueRepository`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` (tùy chọn, mặc định tạo mới `IssueRepository`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Issues\IssueRepository` vào thuộc tính chỉ đọc `$this->repository`.
     *
     * Cách hoạt động:
     * - Bước 1: Gán `$repository` vào thuộc tính để hàm `run()` dùng khi truy vấn timeline.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Chức năng:
     * - Tải một trang (50 mục) dòng thời gian bình luận và sự kiện của một issue cụ thể.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     *   + `$number`: số thứ tự của issue.
     *   + `$page`: số trang cần tải (mặc định `1`, tối đa `10000`).
     * - Đầu ra: Mảng gồm `items` (danh sách sự kiện đã chuẩn hóa), `page` (trang hiện tại),
     *   và `hasNext` (`true` nếu trang hiện tại đủ 50 mục và có thể còn trang sau).
     *
     * Gọi đến đâu:
     * - Gọi `$this->repository->open($owner, $repo)` để xác thực kho.
     * - Gọi `$this->repository->read($scope, $number)` để đảm bảo issue hợp lệ.
     * - Gọi `$this->repository->access->get($scope, 'issues/{number}/timeline?per_page=50&page=...')`.
     * - Ném `App\GitHub\GitHubException` khi trang không hợp lệ (400) hoặc dữ liệu sai (502).
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$page` nằm trong khoảng 1..10000.
     * - Bước 2: Mở `$scope` và đọc issue để đảm bảo đó là một issue thực thụ.
     * - Bước 3: Gọi Timeline API lấy 50 mục của trang `$page` và kiểm tra kết quả là danh sách.
     * - Bước 4: Duyệt từng sự kiện, phân biệt cách lấy tác giả (bình luận `commented` dùng trường
     *   `user`, còn các sự kiện khác dùng `actor`), rồi gom tất cả các trường hiển thị vào mảng sạch.
     * - Bước 5: Trả về `items`, `page`, và `hasNext` (dựa trên việc trang này có đủ 50 mục hay không).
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
