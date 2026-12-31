<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý việc đăng một BÌNH LUẬN MỚI (comment) vào một Issue đang có
 *   trên GitHub.
 * - Trước khi đăng, file kiểm tra nội dung bình luận không rỗng/không quá dài,
 *   đồng thời kiểm tra kho không bị lưu trữ (archived) và cuộc thảo luận của
 *   issue chưa bị khóa với tài khoản hiện tại.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API thêm bình luận cho issue trên backend.
 * - Gọi tới:
 *   + `App\GitHub\Labels\LabelInput::text()` để kiểm tra độ dài và nội dung văn bản.
 *   + `App\GitHub\Issues\IssueRepository` (`open()`, `read()`, `normalize()`).
 *   + `$this->repository->access->mutate($scope, 'issues/{number}/comments', 'POST', ...)`
 *     để gửi bình luận lên GitHub.
 *   + `App\GitHub\GitHubException` khi không có quyền bình luận hoặc phản hồi thiếu ID.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra nội dung bình luận (`$body`) bắt buộc có chữ và tối đa 65.536 ký tự.
 * 2. Mở `$scope` của kho và đọc thông tin issue số `$number` để biết quyền bình luận
 *    (`canComment`).
 * 3. Nếu không được phép bình luận (kho archived hoặc issue đã khóa), chặn và báo lỗi 403.
 * 4. Gửi `POST` tạo bình luận lên GitHub, kiểm tra phản hồi có số `id` nguyên hợp lệ
 *    rồi trả về `['id' => ...]`.
 * ============================================================================
 */
namespace App\GitHub\Issues\Discussion;

use App\GitHub\GitHubException;
use App\GitHub\Issues\IssueRepository;
use App\GitHub\Labels\LabelInput;

final class CreateIssueComment
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `CreateIssueComment` với kho tiện ích `IssueRepository`.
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
     * - Đăng một bình luận mới vào issue số `$number` của kho `$owner/$repo` trên GitHub.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     *   + `$number`: số thứ tự của issue (ví dụ: 42).
     *   + `$body`: nội dung bình luận (Markdown/văn bản thuần, tối đa 65.536 ký tự).
     * - Đầu ra: Mảng `['id' => int]` chứa mã ID của bình luận vừa tạo.
     *
     * Gọi đến đâu:
     * - Gọi `LabelInput::text($body, 65536, true)` để kiểm tra nội dung bình luận.
     * - Gọi `$this->repository->open($owner, $repo)` và `$this->repository->read($scope, $number)`.
     * - Gọi `$this->repository->normalize(..., $scope)` để tính cờ `canComment`.
     * - Gọi `$this->repository->access->mutate($scope, 'issues/{number}/comments', 'POST', ['body' => $body])`.
     * - Ném `App\GitHub\GitHubException` khi bị khóa quyền (403) hoặc phản hồi thiếu ID (502).
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$body` phải có nội dung hợp lệ (không rỗng, không vượt 65.536 ký tự).
     * - Bước 2: Mở `$scope`, tải issue hiện tại và chuẩn hóa để lấy cờ `canComment`.
     * - Bước 3: Nếu `canComment` là false (kho archived hoặc thảo luận bị khóa), ném lỗi 403.
     * - Bước 4: Gửi yêu cầu `POST` đăng bình luận; kiểm tra GitHub trả về `id` kiểu số nguyên
     *   để phòng trường hợp người dùng gửi lặp do không chắc đã lưu thành công hay chưa.
     */
    public function run(string $owner, string $repo, int $number, string $body): array
    {
        // Nội dung bình luận bắt buộc không rỗng và tuân thủ giới hạn tối đa 65.536 ký tự của GitHub
        LabelInput::text($body, 65536, true);
        $scope = $this->repository->open($owner, $repo);
        // Đọc lại issue hiện tại để kiểm tra kho có bị archived hay thảo luận có bị khóa (locked) không
        $issue = $this->repository->normalize($this->repository->read($scope, $number), $scope);
        if (!$issue['canComment']) throw new GitHubException('Không thể bình luận: repository archived hoặc cuộc thảo luận đã khóa với tài khoản này.', 403);
        $comment = $this->repository->access->mutate($scope, 'issues/' . $number . '/comments', 'POST', ['body' => $body])['data'];
        // Xác nhận phản hồi có ID số nguyên để người dùng không gửi trùng nếu mạng/API trả về bất thường
        if (!is_int($comment['id'] ?? null)) throw new GitHubException('GitHub trả về bình luận thiếu ID. Hãy tải lại lịch sử trước khi gửi lại.', 502);
        return ['id' => $comment['id']];
    }
}
