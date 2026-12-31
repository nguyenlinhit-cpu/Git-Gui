<?php
/**
 * Làm gì: Nhờ GitHub dựng bản xem trước cho nội dung bài viết trước khi đăng.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 */


declare(strict_types=1);


namespace App\GitHub\Issues;
use App\GitHub\Labels\LabelInput;
final class PreviewMarkdown
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để nhờ GitHub dựng bản xem trước cho nội dung bài viết trước khi đăng.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Làm gì: Nhờ GitHub dựng bản xem trước cho nội dung bài viết trước khi đăng.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Nhờ GitHub dựng bản xem trước cho nội dung bài viết trước khi đăng.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Labels/LabelInput.php: kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
     * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
     */
    public function run(string $owner, string $repo, string $text): string
    {
        LabelInput::text($text, 65536);
        $scope = $this->repository->open($owner, $repo);
        return $this->repository->access->markdown($scope, $text);
    }
}
