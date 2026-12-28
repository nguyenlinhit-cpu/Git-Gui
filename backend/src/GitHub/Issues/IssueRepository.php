<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này là "trung tâm tiện ích dùng chung" cho toàn bộ các chức năng liên
 *   quan đến Issue trên GitHub (xem danh sách, xem chi tiết, tạo mới, cập nhật,
 *   bình luận, xem trước Markdown...).
 * - Thay vì để mỗi hành động tự viết lại việc kiểm tra kho có bật Issues không,
 *   tự phân biệt Issue với Pull Request, tự tính quyền sửa/bình luận hay tự kiểm
 *   tra danh sách nhãn/người phụ trách, tất cả được gom gọn vào 5 hàm trong file này.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `CreateIssue`, `UpdateIssue`, `GetIssue`, `ListIssues`,
 *   `GetIssueOptions`, `PreviewMarkdown`, `CreateIssueComment`, `GetIssueActivity`.
 * - Gọi tới:
 *   + `App\GitHub\Repository\RepositoryAccess` (`open()`, `get()`, `all()`) để giao tiếp GitHub API.
 *   + `App\GitHub\Labels\LabelInput` (`normalize()`, `text()`) để chuẩn hóa nhãn và kiểm tra văn bản.
 *   + `App\GitHub\GitHubException` khi kho tắt Issues, sai quyền, hoặc dữ liệu không hợp lệ.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `open()`: mở kho GitHub và đảm bảo tính năng Issues đang bật (không trả 410).
 * 2. `read()`: tải một issue theo số thứ tự và từ chối nếu số đó thực ra là Pull Request.
 * 3. `normalize()`: biến đổi JSON thô từ GitHub thành mảng sạch kèm cờ quyền hạn
 *    (`isOwner`, `canEdit`, `canComment`...).
 * 4. `content()` & `metadata()`: kiểm tra, lọc sạch dữ liệu đầu vào trước khi gửi tạo/sửa issue.
 * ============================================================================
 */
namespace App\GitHub\Issues;
use App\GitHub\Repository\RepositoryAccess;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class IssueRepository
{
    /**
     * Chức năng:
     * - Khởi tạo `IssueRepository` với công cụ truy cập API kho lưu trữ `RepositoryAccess`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$access` (tùy chọn, mặc định tạo mới `RepositoryAccess`; thuộc tính công khai
     *   chỉ đọc để các lớp Issue khác có thể gọi trực tiếp `get`/`mutate`/`searchIssues`/`markdown`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Repository\RepositoryAccess` vào `$this->access`.
     *
     * Cách hoạt động:
     * - Bước 1: Gán `$access` vào thuộc tính công khai chỉ đọc để toàn bộ module Issues dùng chung.
     */
    public function __construct(public readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Chức năng:
     * - Mở ngữ cảnh truy cập (`$scope`) cho một kho GitHub và kiểm tra chắc chắn kho đó
     *   đang bật tính năng Issues.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$owner` (chủ kho), `$repo` (tên kho).
     * - Đầu ra: Mảng `$scope` chứa thông tin kho, quyền hạn người xem (`viewer`, `canWrite`,
     *   `canManageIssues`, `metadata`...). Ném `GitHubException` (410) nếu kho đã tắt Issues.
     *
     * Gọi đến đâu:
     * - Gọi `$this->access->open($owner, $repo)` để xác thực và tải metadata của kho.
     * - Ném `App\GitHub\GitHubException` nếu `has_issues === false`.
     *
     * Cách hoạt động:
     * - Bước 1: Gọi `RepositoryAccess::open()` để lấy `$scope`.
     * - Bước 2: Kiểm tra cờ `metadata.has_issues`; nếu bằng `false` thì chặn ngay bằng lỗi 410 (Gone).
     * - Bước 3: Trả về `$scope` hợp lệ.
     */
    public function open(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        // Nếu chủ kho đã tắt tab Issues trong phần cài đặt GitHub thì trả mã 410 để dừng sớm
        if (($scope['metadata']['has_issues'] ?? true) === false) throw new GitHubException('Repository chưa bật Issues.', 410);
        return $scope;
    }

    /**
     * Chức năng:
     * - Đọc dữ liệu thô của một issue theo số thứ tự và đảm bảo đối tượng đó là Issue
     *   chứ không phải Pull Request (vì GitHub dùng chung số thứ tự cho cả Issue và PR).
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$scope` (ngữ cảnh kho từ `open()`), `$number` (số thứ tự issue >= 1).
     * - Đầu ra: Mảng dữ liệu thô của issue từ GitHub API. Ném `GitHubException` (400) nếu
     *   `$number < 1` hoặc đó là Pull Request.
     *
     * Gọi đến đâu:
     * - Gọi `$this->access->get($scope, 'issues/{number}')` để tải dữ liệu từ GitHub.
     * - Ném `App\GitHub\GitHubException` nếu số không hợp lệ hoặc là Pull Request.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$number` phải lớn hơn hoặc bằng 1.
     * - Bước 2: Gọi API GitHub `issues/{number}`.
     * - Bước 3: Kiểm tra khóa `pull_request` — nếu có nghĩa là số này thuộc về một PR chứ
     *   không phải Issue thuần túy, nên chặn lại và báo lỗi 400.
     */
    public function read(array $scope, int $number): array
    {
        if ($number < 1) throw new GitHubException('Số issue không hợp lệ.', 400);
        $issue = $this->access->get($scope, 'issues/' . $number);
        // API /issues/{number} của GitHub trả về cả PR (có thêm trường pull_request) -> chặn nhầm lẫn
        if (isset($issue['pull_request'])) throw new GitHubException('Đây là pull request, không phải issue.', 400);
        return $issue;
    }

    /**
     * Chức năng:
     * - Chuẩn hóa dữ liệu thô của một issue từ GitHub thành cấu trúc sạch, đầy đủ thông tin
     *   hiển thị và tính sẵn các cờ quyền hạn (`isOwner`, `authorIsOwner`, `canComment`, `canEdit`).
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$issue` (mảng thô từ GitHub API), `$scope` (ngữ cảnh kho chứa thông tin viewer & quyền).
     * - Đầu ra: Mảng chuẩn hóa gồm thông tin nội dung (`number`, `title`, `body`, `state`, `stateReason`,
     *   `planningStatus`, `labels`, `assignees`, `type`, `comments`...) và quyền (`isOwner`, `canComment`, `canEdit`).
     *
     * Gọi đến đâu:
     * - Gọi `LabelInput::normalize(...)` để chuẩn hóa từng nhãn gắn trên issue.
     * - Ném `App\GitHub\GitHubException` (502) nếu thiếu trường bắt buộc `number` hoặc `title`.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `number` (số nguyên) và `title` (chuỗi); nếu thiếu báo lỗi 502.
     * - Bước 2: Xác định tác giả issue (`$author`), chủ sở hữu kho (`$owner`) và kiểm tra xem
     *   người đang xem có phải là chủ kho (`$isOwner`) hay không (so sánh không phân biệt hoa/thường).
     * - Bước 3: Tính cờ `canComment` (đã đăng nhập, kho chưa archived, và issue chưa khóa hoặc người xem có quyền ghi)
     *   và `canEdit` (kho chưa archived, và người xem có quyền quản lý issue hoặc chính là tác giả).
     * - Bước 4: Rút trích an toàn các trường còn lại (nhãn, người phụ trách, loại issue, trạng thái kế hoạch).
     */
    public function normalize(array $issue, array $scope): array
    {
        if (!is_int($issue['number'] ?? null) || !is_string($issue['title'] ?? null)) throw new GitHubException('GitHub trả về issue không hợp lệ.', 502);
        $author = is_string($issue['user']['login'] ?? null) ? $issue['user']['login'] : '';
        $owner = $scope['metadata']['owner']['login'] ?? $scope['owner'];
        $isOwner = $scope['viewer'] !== '' && strcasecmp($scope['viewer'], $owner) === 0;
        // Tính sẵn các cờ quyền hạn (canComment, canEdit) và chuẩn hóa mọi trường để giao diện dùng trực tiếp
        return ['isOwner' => $isOwner, 'authorIsOwner' => $author !== '' && strcasecmp($author, $owner) === 0,
            'canComment' => $scope['viewer'] !== '' && empty($scope['metadata']['archived']) && (empty($issue['locked']) || $scope['canWrite']),
            'locked' => !empty($issue['locked']),
            'planningStatus' => is_string($issue['status'] ?? null) ? $issue['status'] : (is_string($issue['status']['name'] ?? null) ? $issue['status']['name'] : null),
            'number' => $issue['number'], 'title' => $issue['title'], 'body' => is_string($issue['body'] ?? null) ? $issue['body'] : '',
            'state' => ($issue['state'] ?? '') === 'closed' ? 'closed' : 'open', 'stateReason' => $issue['state_reason'] ?? null,
            'author' => $author, 'createdAt' => $issue['created_at'] ?? '', 'updatedAt' => $issue['updated_at'] ?? '',
            'url' => is_string($issue['html_url'] ?? null) ? $issue['html_url'] : '', 'comments' => (int) ($issue['comments'] ?? 0),
            'labels' => array_map(LabelInput::normalize(...), array_values(array_filter($issue['labels'] ?? [], 'is_array'))),
            'assignees' => array_values(array_filter(array_column($issue['assignees'] ?? [], 'login'), 'is_string')),
            'type' => is_string($issue['type']['name'] ?? null) ? $issue['type']['name'] : null,
            'canEdit' => empty($scope['metadata']['archived']) && ($scope['canManageIssues'] || ($author !== '' && strcasecmp($author, $scope['viewer']) === 0))];
    }

    /**
     * Chức năng:
     * - Kiểm tra và rút trích phần nội dung văn bản (`title`, `body`) từ dữ liệu người dùng gửi lên
     *   khi tạo hoặc cập nhật issue.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$input` (mảng dữ liệu người dùng gửi lên, có thể chứa `title` và/hoặc `body`).
     * - Đầu ra: Mảng `$payload` chỉ chứa các trường `title`/`body` đã qua kiểm duyệt (riêng `title`
     *   được cắt khoảng trắng thừa ở hai đầu).
     *
     * Gọi đến đâu:
     * - Gọi `LabelInput::text($input[$field], $limit, $field === 'title')` để kiểm tra độ dài và ký tự.
     * - Ném `App\GitHub\GitHubException` (400) nếu không phải chuỗi hoặc vi phạm giới hạn.
     *
     * Cách hoạt động:
     * - Bước 1: Duyệt qua hai trường `title` (tối đa 256 ký tự, bắt buộc không rỗng) và `body`
     *   (tối đa 65.536 ký tự, được phép rỗng).
     * - Bước 2: Nếu trường có mặt trong `$input`, kiểm tra phải là chuỗi, chạy `LabelInput::text()`
     *   rồi đưa vào `$payload` (riêng `title` được `trim()`).
     */
    public function content(array $input): array
    {
        $payload = [];
        // Kiểm tra giới hạn GitHub: tiêu đề tối đa 256 ký tự (bắt buộc), mô tả tối đa 65.536 ký tự (tùy chọn)
        foreach (['title' => 256, 'body' => 65536] as $field => $limit) if (array_key_exists($field, $input)) {
            if (!is_string($input[$field])) throw new GitHubException('Nội dung issue phải là văn bản.', 400);
            LabelInput::text($input[$field], $limit, $field === 'title');
            $payload[$field] = $field === 'title' ? trim($input[$field]) : $input[$field];
        }
        return $payload;
    }

    /**
     * Chức năng:
     * - Kiểm tra quyền và xác thực các trường siêu dữ liệu (`labels`, `assignees`, `type`)
     *   so với danh sách thực tế đang khả dụng trên kho GitHub trước khi lưu vào issue.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: ngữ cảnh kho từ `open()`.
     *   + `$input`: dữ liệu người dùng gửi lên (có thể chứa `labels`, `assignees`, `type`).
     *   + `$existing`: dữ liệu issue hiện tại (nếu đang cập nhật), dùng để vẫn cho phép giữ lại
     *     những nhãn đã bị lưu trữ (archived) nhưng đang gắn sẵn trên issue.
     * - Đầu ra: Mảng các trường metadata hợp lệ (đã loại trùng lặp cho `labels`/`assignees`).
     *
     * Gọi đến đâu:
     * - Gọi `$this->access->all($scope, 'labels'|'assignees')` để tải danh sách khả dụng.
     * - Gọi `$this->access->get($scope, 'issue-types')` khi có chọn loại issue (`type`).
     * - Ném `App\GitHub\GitHubException` (403 nếu thiếu quyền ghi, 400 nếu chọn giá trị không hợp lệ).
     *
     * Cách hoạt động:
     * - Bước 1: Lọc lấy các khóa `labels`, `assignees`, `type` trong `$input`; nếu không có khóa nào
     *   thì trả mảng rỗng ngay.
     * - Bước 2: Kiểm tra `$scope['canWrite']`; không có quyền ghi thì báo lỗi 403.
     * - Bước 3: Với `labels` và `assignees`, kiểm tra danh sách tối đa 100 chuỗi không rỗng, tải danh
     *   sách khả dụng từ GitHub (riêng nhãn bỏ qua nhãn đã archived trừ nhãn đang gắn sẵn ở `$existing`),
     *   đối chiếu bằng `array_diff` và loại bỏ phần tử trùng lặp.
     * - Bước 4: Với `type` (nếu khác `null`), kiểm tra là chuỗi và nằm trong các loại issue đang bật
     *   (`is_enabled !== false`) của kho.
     */
    public function metadata(array $scope, array $input, array $existing = []): array
    {
        $fields = array_intersect_key($input, array_flip(['labels', 'assignees', 'type']));
        if (!$fields) return [];
        if (!$scope['canWrite']) throw new GitHubException('Cần quyền ghi để đặt label, assignee hoặc loại issue.', 403);
        foreach (['labels' => 'labels', 'assignees' => 'assignees'] as $field => $endpoint) if (array_key_exists($field, $fields)) {
            if (!is_array($fields[$field]) || !array_is_list($fields[$field]) || count($fields[$field]) > 100) throw new GitHubException('Danh sách ' . $field . ' không hợp lệ.', 400);
            foreach ($fields[$field] as $value) if (!is_string($value) || $value === '') throw new GitHubException('Giá trị ' . $field . ' không hợp lệ.', 400);
            $available = $this->access->all($scope, $endpoint);
            // Không cho gắn thêm nhãn đã archived, nhưng vẫn cho giữ nguyên nhãn archived đã gắn sẵn trên issue cũ
            if ($field === 'labels') $available = array_filter($available, static fn ($label) => empty($label['archived_at']) || in_array($label['name'], array_column($existing['labels'] ?? [], 'name'), true));
            $names = array_column($available, $field === 'labels' ? 'name' : 'login');
            if (array_diff($fields[$field], $names)) throw new GitHubException('Label hoặc assignee không còn khả dụng. Hãy tải lại các lựa chọn.', 400);
            $fields[$field] = array_values(array_unique($fields[$field]));
        }
        if (array_key_exists('type', $fields) && $fields['type'] !== null) {
            if (!is_string($fields['type'])) throw new GitHubException('Loại issue không hợp lệ.', 400);
            $types = $this->access->get($scope, 'issue-types');
            // Chỉ chấp nhận các loại issue đang được bật trong kho
            $types = array_filter($types, static fn ($type) => ($type['is_enabled'] ?? true) !== false);
            if (!in_array($fields['type'], array_column($types, 'name'), true)) throw new GitHubException('Loại issue không được repo hỗ trợ.', 400);
        }
        return $fields;
    }
}
