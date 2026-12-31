<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý việc TẠO MỚI một Issue (phiếu báo lỗi / yêu cầu tính năng /
 *   đầu việc) trên kho lưu trữ GitHub.
 * - Trước khi gửi yêu cầu lên GitHub, file sẽ kiểm tra tiêu đề, nội dung, nhãn,
 *   người phụ trách và (nếu có) trạng thái lập kế hoạch (`status` như Draft,
 *   Backlog, Todo, In progress, In review) rồi trả về issue vừa tạo ở dạng chuẩn.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API tạo mới issue khi người dùng bấm nút
 *   "Tạo issue" trên giao diện.
 * - Gọi tới:
 *   + `IssueRepository` (`open()`, `content()`, `metadata()`, `normalize()`).
 *   + `$this->repository->access->get($scope, 'planning-statuses')` để xác minh
 *     trạng thái lập kế hoạch mà kho hỗ trợ.
 *   + `$this->repository->access->mutate($scope, 'issues', 'POST', $payload)`
 *     để gửi lệnh tạo issue lên GitHub API.
 *   + `App\GitHub\GitHubException` khi thiếu tiêu đề, sai trạng thái hoặc thiếu quyền.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở `$scope` của kho GitHub và đảm bảo kho có bật tính năng Issues.
 * 2. Kiểm tra và gom nội dung cơ bản (`title`, `body`) + siêu dữ liệu (`labels`,
 *    `assignees`, `type`...).
 * 3. Nếu người dùng có chọn `status`, kiểm tra danh sách cho phép, kiểm tra quyền
 *    ghi (`canWrite`) và đối chiếu với danh sách `planning-statuses` của kho.
 * 4. Gửi yêu cầu `POST /issues` lên GitHub và chuẩn hóa kết quả trả về.
 * ============================================================================
 */
namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
final class CreateIssue
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `CreateIssue` với kho tiện ích xử lý issue `IssueRepository`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` (tùy chọn, mặc định tạo mới `IssueRepository`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Issues\IssueRepository` vào thuộc tính `$this->repository`.
     *
     * Cách hoạt động:
     * - Bước 1: Gán đối tượng `$repository` vào thuộc tính chỉ đọc để hàm `run()` sử dụng.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Chức năng:
     * - Kiểm tra dữ liệu đầu vào và gửi yêu cầu tạo một issue mới trên kho GitHub.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     *   + `$input`: mảng dữ liệu người dùng nhập (`title` bắt buộc, `body`, `labels`,
     *     `assignees`, `type`, `status` tùy chọn).
     * - Đầu ra: Mảng thông tin issue vừa được tạo đã chuẩn hóa qua `IssueRepository::normalize()`.
     *
     * Gọi đến đâu:
     * - Gọi `$this->repository->open($owner, $repo)` để xác thực kho và quyền ghi.
     * - Gọi `$this->repository->content($input)` và `$this->repository->metadata($scope, $input)`.
     * - Gọi `$this->repository->access->get($scope, 'planning-statuses')` (nếu có truyền `status`).
     * - Gọi `$this->repository->access->mutate($scope, 'issues', 'POST', $payload)` để tạo issue.
     * - Gọi `$this->repository->normalize($result['data'], $scope)` để chuẩn hóa kết quả.
     *
     * Cách hoạt động:
     * - Bước 1: Mở `$scope` kho lưu trữ và lấy phần `content` (`title`, `body`); nếu thiếu
     *   tiêu đề thì báo lỗi 400 ngay.
     * - Bước 2: Ghép thêm phần `metadata` (nhãn, người phụ trách, loại issue) vào `$payload`.
     * - Bước 3: Nếu có truyền `status`: kiểm tra nằm trong 5 trạng thái hợp lệ, kiểm tra
     *   người dùng có quyền ghi (`canWrite`), rồi gọi API `planning-statuses` kiểm tra kho
     *   có hỗ trợ trạng thái đó không (trừ `'Draft'` luôn hợp lệ).
     * - Bước 4: Gửi `POST` tạo issue lên GitHub và chuẩn hóa đối tượng issue trả về.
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
