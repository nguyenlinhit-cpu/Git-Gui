<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này tìm kiếm và liệt kê danh sách Issue của một kho GitHub theo trang
 *   (30 issue/trang), hỗ trợ lọc theo trạng thái (`open`/`closed`), từ khóa tìm
 *   kiếm trong tiêu đề/nội dung, nhãn (`label`), tác giả (`author`), người phụ
 *   trách (`assignee`), loại issue (`type`) và thứ tự sắp xếp.
 * - Đồng thời file còn đếm song song tổng số issue của trạng thái còn lại (ví dụ
 *   đang xem tab "Đang mở" thì cũng lấy luôn số lượng tab "Đã đóng") để hiển thị
 *   con số trên 2 tab bộ lọc.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API danh sách issue khi mở tab Issues hoặc
 *   khi người dùng tìm kiếm/lọc/chuyển trang.
 * - Gọi tới:
 *   + `IssueRepository` (`open()`, `normalize()`) và `$this->repository->access->searchIssues()`.
 *   + `App\GitHub\Labels\LabelInput` (`text()`, `name()`) để kiểm tra từ khóa và nhãn.
 *   + `App\GitHub\GitHubException` khi tham số lọc sai hoặc phản hồi tìm kiếm lỗi.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tính hợp lệ của trạng thái, số trang (tối đa 34 vì GitHub Search
 *    chỉ trả tối đa 1.000 kết quả), từ khóa, nhãn, các bộ lọc và kiểu sắp xếp.
 * 2. Dựng câu truy vấn tìm kiếm an toàn kiểu GitHub Search (bọc dấu ngoặc kép
 *    và khử ký tự gây phá vỡ cú pháp tìm kiếm).
 * 3. Gọi `searchIssues()` 2 lần: 1 lần lấy danh sách của trạng thái đang xem,
 *    1 lần lấy `total_count` của trạng thái đối diện.
 * 4. Lọc kỹ lại kết quả (loại bỏ Pull Request và đảm bảo đúng kho hiện tại),
 *    chuẩn hóa từng issue rồi trả về kèm thông tin phân trang và đếm số lượng.
 * ============================================================================
 */
namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class ListIssues
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `ListIssues` với kho tiện ích `IssueRepository`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` (tùy chọn, mặc định tạo mới `IssueRepository`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Issues\IssueRepository` vào thuộc tính `$this->repository`.
     *
     * Cách hoạt động:
     * - Bước 1: Gán `$repository` vào thuộc tính chỉ đọc để hàm `run()` sử dụng.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Chức năng:
     * - Tìm kiếm, lọc, sắp xếp và phân trang danh sách issue của kho `$owner/$repo`,
     *   đồng thời trả về số lượng issue của cả hai trạng thái mở/đóng.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`, `$repo`: tên chủ kho và tên kho lưu trữ.
     *   + `$state`: trạng thái cần xem (`'open'` hoặc `'closed'`, mặc định `'open'`).
     *   + `$query`: từ khóa tìm trong tiêu đề và nội dung (tối đa 256 ký tự).
     *   + `$label`: tên nhãn cần lọc (tùy chọn).
     *   + `$page`: số trang cần tải (`1..34`, vì 34 x 30 ~ trần 1.000 kết quả của GitHub Search).
     *   + `$filters`: mảng bộ lọc tùy chọn gồm `author`, `assignee`, `type`, `sort`.
     * - Đầu ra: Mảng gồm `items` (issue đã chuẩn hóa), `total`, `counts` (`open` & `closed`),
     *   `page`, `hasNext`, `limited` (vượt trần 1.000), `incomplete`, `canCreate`.
     *
     * Gọi đến đâu:
     * - Gọi `LabelInput::text()` và `LabelInput::name()` để kiểm tra đầu vào.
     * - Gọi `$this->repository->open($owner, $repo)` để xác thực kho.
     * - Gọi `$this->repository->access->searchIssues(...)` hai lần (cho `$state` và `$otherState`).
     * - Gọi `$this->repository->normalize($issue, $scope)` cho từng issue hợp lệ.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$state`, `$page` (1..34), `$query`, `$label` và mở `$scope`.
     * - Bước 2: Dùng hàm ẩn danh `$quote` làm sạch dấu ngoặc kép/gạch ngược/xuống dòng, rồi ghép
     *   chuỗi truy vấn GitHub Search (`repo:owner/repo is:issue ...`) theo các bộ lọc đã nhập.
     * - Bước 3: Kiểm tra kiểu sắp xếp (`created-desc`, `created-asc`, `updated-desc`, `comments-desc`)
     *   và tách thành tên trường + chiều sắp xếp (`asc`/`desc`).
     * - Bước 4: Gọi `searchIssues` cho trạng thái chính (30 mục/trang) và cho trạng thái ngược lại
     *   (chỉ lấy 1 mục để đọc `total_count`).
     * - Bước 5: Lọc bảo vệ: bỏ qua mọi bản ghi là Pull Request hoặc không thuộc đúng đường dẫn kho
     *   `$scope['path']`, chuẩn hóa phần còn lại rồi trả kèm cờ phân trang (`hasNext`, `limited`, `incomplete`).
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
