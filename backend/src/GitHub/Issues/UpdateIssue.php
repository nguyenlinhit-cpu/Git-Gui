<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý việc CẬP NHẬT một Issue đã tồn tại trên GitHub: sửa tiêu đề,
 *   sửa nội dung mô tả, đổi nhãn/người phụ trách/loại issue, đóng hoặc mở lại
 *   issue, đổi trạng thái lập kế hoạch (Draft/Backlog/Todo/In progress/In review/
 *   Done/Not planned/Duplicate) và gắn liên kết tới issue gốc khi đóng với lý do
 *   trùng lặp (`Duplicate`).
 * - Hiểu nôm na đây là "bộ điều phối chỉnh sửa toàn diện" đảm bảo mọi tổ hợp
 *   trạng thái, lý do đóng và quyền hạn đều nhất quán trước khi gửi `PATCH` lên GitHub.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API cập nhật issue trên backend.
 * - Gọi tới:
 *   + `IssueRepository` (`open()`, `read()`, `normalize()`, `content()`, `metadata()`).
 *   + `$this->repository->access->get($scope, 'planning-statuses')` để kiểm tra trạng
 *     thái lập kế hoạch mà kho hỗ trợ.
 *   + `$this->repository->access->mutate($scope, 'issues/{number}', 'PATCH', $payload)`
 *     để lưu thay đổi lên GitHub.
 *   + `App\GitHub\GitHubException` khi thiếu quyền hoặc dữ liệu cập nhật mâu thuẫn.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở `$scope`, đọc issue hiện tại và kiểm tra người dùng có quyền sửa (`canEdit`).
 * 2. Gom các trường nội dung (`title`, `body`) và siêu dữ liệu (`labels`, `assignees`, `type`).
 * 3. Xử lý đóng/mở cơ bản (`state` -> tự gán `state_reason` là `reopened` hoặc `completed`).
 * 4. Nếu có đụng tới menu trạng thái nâng cao (`status`, `state_reason`, `duplicateNumber`):
 *    bắt buộc phải là chủ kho (`isOwner`), kiểm tra khớp logic giữa `status` - `state` -
 *    `state_reason`, và nếu là `duplicate` thì tra cứu ID thật của issue gốc.
 * 5. Nếu có ít nhất 1 trường thay đổi, gửi `PATCH` lên GitHub và chuẩn hóa kết quả trả về.
 * ============================================================================
 */
namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
final class UpdateIssue
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `UpdateIssue` với lớp tiện ích `IssueRepository`.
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
     * - Kiểm tra quyền, xác thực tính nhất quán của dữ liệu chỉnh sửa và gửi yêu cầu `PATCH`
     *   cập nhật issue số `$number` trên kho `$owner/$repo`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`, `$repo`: tên chủ kho và tên kho lưu trữ.
     *   + `$number`: số thứ tự của issue cần cập nhật.
     *   + `$input`: mảng các trường cần sửa (`title`, `body`, `labels`, `assignees`, `type`,
     *     `state`, `status`, `state_reason`, `duplicateNumber`).
     * - Đầu ra: Mảng thông tin issue sau khi cập nhật đã chuẩn hóa qua `IssueRepository::normalize()`.
     *
     * Gọi đến đâu:
     * - Gọi `$this->repository->open($owner, $repo)` và `$this->repository->read($scope, $number)`.
     * - Gọi `$this->repository->normalize(...)`, `content($input)`, `metadata($scope, $input, $existing)`.
     * - Gọi `$this->repository->access->get($scope, 'planning-statuses')` nếu cập nhật `status`.
     * - Gọi `$this->repository->read($scope, $duplicate)` để lấy ID thật của issue gốc khi đóng trùng lặp.
     * - Gọi `$this->repository->access->mutate($scope, 'issues/{number}', 'PATCH', $payload)`.
     *
     * Cách hoạt động:
     * - Bước 1: Mở `$scope`, đọc issue hiện tại `$existing`; nếu `canEdit` là false thì ném lỗi 403.
     * - Bước 2: Trích lọc `content` và `metadata` hợp lệ vào `$payload`.
     * - Bước 3: Nếu có truyền `state` (`open`/`closed`), đặt `state` và gán lý do mặc định
     *   (`reopened` nếu mở lại, `completed` nếu đóng).
     * - Bước 4: Nếu có truyền `status`, `state_reason` hoặc `duplicateNumber`:
     *   + Chỉ chủ kho (`isOwner`) mới được dùng menu trạng thái nâng cao này (ngược lại báo 403).
     *   + Với `status`: kiểm tra hợp lệ và được kho hỗ trợ; suy ra `state` (`Done`/`Not planned`/
     *     `Duplicate` tương ứng `closed`, các trạng thái khác tương ứng `open`), kiểm tra không mâu
     *     thuẫn với `input['state']`, rồi gán cả `status`, `state`, `state_reason`.
     *   + Với `state_reason`: chỉ chấp nhận khi đang đóng (`closed`) và phải khớp với `status` (nếu có).
     *   + Với lý do `duplicate`: bắt buộc có `duplicateNumber` hợp lệ và khác chính issue hiện tại,
     *     đọc issue gốc để lấy `duplicate_issue_id`; ngược lại nếu không đóng Duplicate mà vẫn gửi
     *     `duplicateNumber` thì báo lỗi 400.
     * - Bước 5: Đảm bảo `$payload` không rỗng, gửi `PATCH` lên GitHub và chuẩn hóa kết quả trả về.
     */
    public function run(string $owner, string $repo, int $number, array $input): array
    {
        $scope = $this->repository->open($owner, $repo);
        $existing = $this->repository->normalize($this->repository->read($scope, $number), $scope);
        if (!$existing['canEdit']) throw new GitHubException('Bạn không có quyền sửa hoặc đóng/mở issue này.', 403);
        // Gom phần nội dung (title/body) và metadata (labels/assignees/type) đã được kiểm duyệt
        $payload = $this->repository->content($input) + $this->repository->metadata($scope, $input, $existing);
        if (array_key_exists('state', $input)) {
            if (!in_array($input['state'], ['open', 'closed'], true)) throw new GitHubException('Trạng thái issue không hợp lệ.', 400);
            $payload['state'] = $input['state'];
            $payload['state_reason'] = $input['state'] === 'open' ? 'reopened' : 'completed';
        }
        // Khối xử lý menu trạng thái nâng cao (chỉ dành cho chủ sở hữu kho lưu trữ)
        if (array_key_exists('status', $input) || array_key_exists('state_reason', $input) || array_key_exists('duplicateNumber', $input)) {
            if (!$existing['isOwner']) throw new GitHubException('Chỉ chủ repo được sử dụng menu trạng thái này.', 403);
            $status = $input['status'] ?? null;
            // Ánh xạ 3 trạng thái kết thúc sang lý do đóng (state_reason) tương ứng của GitHub
            $closedStatuses = ['Done' => 'completed', 'Not planned' => 'not_planned', 'Duplicate' => 'duplicate'];
            if (array_key_exists('status', $input)) {
                if (!is_string($status) || !in_array($status, ['Draft', 'Backlog', 'Todo', 'In progress', 'In review', 'Done', 'Not planned', 'Duplicate'], true)) {
                    throw new GitHubException('Trạng thái issue không hợp lệ.', 400);
                }
                $statuses = $this->repository->access->get($scope, 'planning-statuses');
                if (!array_is_list($statuses)) throw new GitHubException('GitHub trả về danh sách trạng thái không hợp lệ.', 502);
                if ($status !== 'Draft' && !in_array($status, array_column($statuses, 'name'), true)) throw new GitHubException('Repository không hỗ trợ trạng thái đã chọn.', 400);
                // Suy ra issue phải ở trạng thái closed hay open dựa vào nhóm trạng thái đã chọn
                $state = isset($closedStatuses[$status]) ? 'closed' : 'open';
                if (isset($input['state']) && $input['state'] !== $state) throw new GitHubException('Trạng thái và trạng thái đóng/mở issue không khớp.', 400);
                $payload['status'] = $status;
                $payload['state'] = $state;
                $payload['state_reason'] = $closedStatuses[$status] ?? 'reopened';
            }
            if (array_key_exists('state_reason', $input)) {
                // Lý do đóng chỉ hợp lệ khi issue đang chuyển sang closed và không mâu thuẫn với planning status
                if (!in_array($input['state_reason'], ['completed', 'not_planned', 'duplicate'], true) || ($payload['state'] ?? null) !== 'closed'
                    || ($status !== null && $input['state_reason'] !== ($closedStatuses[$status] ?? null))) throw new GitHubException('Lý do đóng issue không hợp lệ.', 400);
                $payload['state_reason'] = $input['state_reason'];
            }
            if (($payload['state_reason'] ?? '') === 'duplicate') {
                // Đóng dạng trùng lặp bắt buộc phải trỏ tới một issue gốc khác có tồn tại để lấy ID nội bộ của GitHub
                $duplicate = $input['duplicateNumber'] ?? null;
                if (!is_int($duplicate) || $duplicate < 1 || $duplicate === $number) throw new GitHubException('Chọn số issue gốc hợp lệ, khác issue hiện tại.', 400);
                $target = $this->repository->read($scope, $duplicate);
                if (!is_int($target['id'] ?? null)) throw new GitHubException('GitHub trả về issue gốc thiếu ID.', 502);
                $payload['duplicate_issue_id'] = $target['id'];
            } elseif (array_key_exists('duplicateNumber', $input)) throw new GitHubException('Chỉ chọn issue gốc khi đóng dưới dạng Duplicate.', 400);
        }
        if (!$payload) throw new GitHubException('Không có thông tin issue cần cập nhật.', 400);
        return $this->repository->normalize($this->repository->access->mutate($scope, 'issues/' . $number, 'PATCH', $payload)['data'], $scope);
    }
}
