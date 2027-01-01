<?php
/**
 * Làm gì: Kiểm tra mã nhận diện bản lưu và gom thông tin bản lưu GitHub theo một cách thống nhất.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\History;
use App\GitHub\GitHubException;

final class CommitData
{
    /**
     * Làm gì: Kiểm tra tính hợp lệ của mã định danh bản lưu (Mã nhận diện bản lưu) trước khi đem đi gọi API GitHub.
     */
    public static function sha(string $sha): string
    {
        // Biểu thức chính quy chỉ cho phép đúng 40 ký tự (SHA-1) hoặc 64 ký tự (SHA-256) hệ hexa
        if (!preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $sha)) throw new GitHubException('SHA commit không hợp lệ.', 400);
        return $sha;
    }

    /**
     * Làm gì: Thống nhất cách viết dữ liệu thô của một bản lưu do GitHub API đưa ra kết quả thành cấu trúc gọn gàng, thống nhất để giao diện hiển thị dễ dàng (tên tác giả, ảnh đại diện, ngày giờ, trạng thái ký...).
     * Cách làm:
     * 1. Kiểm tra item phải là mảng, có mã nhận diện bản lưu đúng định dạng 40/64 ký tự hexa và có commit.message dạng chuỗi; nếu thiếu thì báo lỗi 502 (dữ liệu từ GitHub không hợp lệ).
     * 2. Lấy hai nhánh phụ commit.author (tác giả viết code) và commit.committer (người ghi nhận bản lưu), mặc định là mảng rỗng nếu thiếu.
     * 3. Trích xuất từng trường an toàn (nếu thiếu thì gán chuỗi rỗng hoặc giá trị mặc định); riêng ngày date ưu tiên lấy ngày của committer, nếu không có mới lấy ngày của author.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function normalize(mixed $item): array
    {
        // Bảo vệ đầu vào: xác nhận dữ liệu GitHub trả về đúng là một đối tượng commit có SHA và nội dung
        if (!is_array($item) || !is_string($item['sha'] ?? null) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $item['sha'])
            || !is_string($item['commit']['message'] ?? null)) throw new GitHubException('GitHub trả về commit thiếu SHA hoặc nội dung.', 502);
        $author = $item['commit']['author'] ?? [];
        $committer = $item['commit']['committer'] ?? [];
        // Đóng gói về bộ khóa cố định; ưu tiên ngày của committer trước rồi mới fallback sang ngày của author
        return ['sha' => $item['sha'], 'message' => $item['commit']['message'],
            'author' => is_string($author['name'] ?? null) ? $author['name'] : '',
            'login' => is_string($item['author']['login'] ?? null) ? $item['author']['login'] : '',
            'avatarUrl' => is_string($item['author']['avatar_url'] ?? null) ? $item['author']['avatar_url'] : '',
            'committer' => is_string($committer['name'] ?? null) ? $committer['name'] : '',
            'date' => is_string($committer['date'] ?? null) ? $committer['date'] : (is_string($author['date'] ?? null) ? $author['date'] : ''),
            'verified' => ($item['commit']['verification']['verified'] ?? false) === true,
            'verificationReason' => is_string($item['commit']['verification']['reason'] ?? null) ? $item['commit']['verification']['reason'] : 'unknown'];
    }
}
