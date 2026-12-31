<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này chuyển đổi đoạn văn bản viết bằng Markdown (do người dùng gõ trong
 *   ô mô tả issue hoặc ô bình luận) thành mã HTML xem trước bằng chính bộ dựng
 *   Markdown của GitHub (nên hỗ trợ đầy đủ cú pháp GitHub như nhắc `#123`,
 *   `@username`, danh sách công việc `- [x]`, khối code...).
 * - Giống như bấm sang tab "Preview" (Xem trước) khi đang soạn thảo trên GitHub.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API xem trước Markdown trên backend.
 * - Gọi tới:
 *   + `App\GitHub\Labels\LabelInput::text()` để kiểm tra độ dài tối đa 65.536 ký tự.
 *   + `IssueRepository::open()` để lấy ngữ cảnh kho (`$scope`) làm ngữ cảnh dựng Markdown.
 *   + `$this->repository->access->markdown($scope, $text)` để gọi GitHub Markdown API.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra chuỗi `$text` không chứa ký tự lỗi và không vượt quá 65.536 ký tự.
 * 2. Mở `$scope` của kho GitHub để GitHub hiểu ngữ cảnh (ví dụ tự gắn link cho `#12`).
 * 3. Gọi API chuyển Markdown sang HTML và trả chuỗi HTML kết quả về.
 * ============================================================================
 */
namespace App\GitHub\Issues;
use App\GitHub\Labels\LabelInput;
final class PreviewMarkdown
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `PreviewMarkdown` với lớp tiện ích `IssueRepository`.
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
     * - Gửi nội dung Markdown lên GitHub API để dựng thành HTML xem trước theo ngữ cảnh
     *   của kho `$owner/$repo`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     *   + `$text`: văn bản Markdown cần xem trước (tối đa 65.536 ký tự, có thể rỗng).
     * - Đầu ra: Chuỗi HTML đã được GitHub dựng sẵn để hiển thị xem trước.
     *
     * Gọi đến đâu:
     * - Gọi `LabelInput::text($text, 65536)` để kiểm tra độ dài và định dạng UTF-8/ký tự.
     * - Gọi `$this->repository->open($owner, $repo)` để xác thực kho.
     * - Gọi `$this->repository->access->markdown($scope, $text)` để chuyển đổi Markdown sang HTML.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$text` hợp lệ và không dài quá 65.536 ký tự.
     * - Bước 2: Mở `$scope` của kho GitHub.
     * - Bước 3: Gửi `$text` tới GitHub Markdown API trong ngữ cảnh `$scope` và trả về chuỗi HTML.
     */
    public function run(string $owner, string $repo, string $text): string
    {
        LabelInput::text($text, 65536);
        $scope = $this->repository->open($owner, $repo);
        return $this->repository->access->markdown($scope, $text);
    }
}
