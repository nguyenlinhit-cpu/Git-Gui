<?php
/**
 * Làm gì: Đăng bình luận mới khi tài khoản có quyền trao đổi trong việc đang xem.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Issues\Discussion;

use App\GitHub\GitHubException;
use App\GitHub\Issues\IssueRepository;
use App\GitHub\Labels\LabelInput;

final class CreateIssueComment
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đăng bình luận mới khi tài khoản có quyền trao đổi trong việc đang xem.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Làm gì: Đăng bình luận mới khi tài khoản có quyền trao đổi trong việc đang xem.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Đăng bình luận mới khi tài khoản có quyền trao đổi trong việc đang xem.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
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
