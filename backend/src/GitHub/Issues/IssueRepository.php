<?php
/**
 * Làm gì: Đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Issues;
use App\GitHub\Repository\RepositoryAccess;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class IssueRepository
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
     */
    public function __construct(public readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Làm gì: Mở ngữ cảnh truy cập (scope) cho một kho GitHub và kiểm tra chắc chắn kho đó đang bật tính năng Issues.
     * Cách làm:
     * 1. Gọi để lấy scope.
     * 2. Kiểm tra cờ metadata.has_issues; nếu bằng sai thì chặn ngay bằng lỗi 410 (Gone).
     * 3. Đưa ra kết quả scope hợp lệ.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
     */
    public function open(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        // Nếu chủ kho đã tắt tab Issues trong phần cài đặt GitHub thì trả mã 410 để dừng sớm
        if (($scope['metadata']['has_issues'] ?? true) === false) throw new GitHubException('Repository chưa bật Issues.', 410);
        return $scope;
    }

    /**
     * Làm gì: Đọc một công việc GitHub và tránh nhầm với đề nghị gộp mã.
     * Cách làm:
     * 1. Kiểm tra số công việc rồi đọc dữ liệu từ GitHub.
     * 2. Từ chối nếu số đó thuộc về một đề nghị gộp mã thay vì công việc.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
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
     * Làm gì: Gom thông tin công việc cùng quyền thao tác của người xem.
     * Cách làm:
     * 1. Lấy nội dung, tác giả, nhãn, người được giao và trạng thái đang có.
     * 2. Nhận biết người xem được sửa, bình luận hay quản lý phần nào.
     * 3. Gom lại theo cách mà danh sách và trang chi tiết cùng sử dụng.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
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
     * Làm gì: Kiểm tra và rút trích phần nội dung văn bản (title, nội dung gửi lên) từ dữ liệu người dùng gửi lên khi tạo hoặc cập nhật issue.
     * Cách làm:
     * 1. Duyệt qua hai trường title (tối đa 256 ký tự, bắt buộc không rỗng) và nội dung gửi lên (tối đa 65.536 ký tự, được phép rỗng).
     * 2. Nếu trường có mặt trong input, kiểm tra phải là chuỗi, chạy rồi đưa vào dữ liệu gửi (riêng title được ).
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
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
     * Làm gì: Kiểm tra các lựa chọn phân loại trước khi lưu công việc.
     * Cách làm:
     * 1. Đọc quyền và các lựa chọn hiện đang có trong kho.
     * 2. Đối chiếu nhãn, người được giao và loại công việc với dữ liệu thật.
     * 3. Chỉ giữ lựa chọn hợp lệ, báo rõ phần chưa được hỗ trợ hoặc không có quyền sửa.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/RepositoryAccess.php: kiểm tra tài khoản, quyền trên kho và cung cấp cách đọc hoặc sửa dữ liệu GitHub.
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
