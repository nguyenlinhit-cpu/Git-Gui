<?php
/**
 * Làm gì: Kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);

namespace App\GitHub\Repository;

use App\GitHub\GitHubException;

final class RepositoryInput
{
    /**
     * Làm gì: Kiểm tra một tên chủ kho hoặc tên kho trước khi ghép vào đường dẫn.
     * Cách làm:
     * 1. Bỏ khoảng trắng ở hai đầu.
     * 2. Từ chối tên rỗng, dấu chấm chỉ thư mục hoặc ký tự không được phép.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function validateSegment(string $value, string $field): string
    {
        $clean = trim($value);
        if ($clean === '' || $clean === '.' || $clean === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $clean) !== 1) {
            throw new GitHubException("Tham số {$field} không hợp lệ.", 400);
        }

        return $clean;
    }

    /**
     * Làm gì: Kiểm tra tên nhánh hoặc mã bản lưu trước khi dùng để đọc kho.
     * Cách làm:
     * 1. Cho phép bỏ trống khi cần dùng nhánh mặc định.
     * 2. Bỏ khoảng trắng và từ chối ký tự điều khiển hoặc tên không an toàn.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function validateRef(?string $ref): ?string
    {
        if ($ref === null) {
            return null;
        }
        $clean = trim($ref);
        if ($clean === '') {
            return null;
        }
        if (preg_match('/[\s\x00-\x1f]/', $clean) === 1 || str_contains($clean, '..')) {
            throw new GitHubException('Tên nhánh/tag không hợp lệ.', 400);
        }

        return $clean;
    }

    /**
     * Làm gì: Kiểm tra đường dẫn tệp không được đi ngược ra ngoài kho.
     * Cách làm:
     * 1. Thống nhất dấu ngăn thư mục và bỏ dấu thừa ở hai đầu.
     * 2. Từ chối ký tự điều khiển, đoạn rỗng và dấu chấm dùng để lùi thư mục.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function validatePath(string $path): string
    {
        $clean = trim(str_replace('\\', '/', $path), '/');
        if ($clean === '') {
            return '';
        }
        if (preg_match('/[\x00-\x1f]/', $clean) === 1) {
            throw new GitHubException('Đường dẫn tệp không hợp lệ.', 400);
        }
        // Chặn mọi phân đoạn rỗng (//) hoặc tương đối (., ..) để ngăn nhảy ra ngoài đường dẫn repo.
        foreach (explode('/', $clean) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new GitHubException('Đường dẫn tệp không hợp lệ.', 400);
            }
        }

        return $clean;
    }

    /**
     * Làm gì: Đổi từng đoạn của đường dẫn thành dạng gửi được qua địa chỉ web mà vẫn giữ dấu ngăn thư mục.
     */
    public static function encodeRepoPath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
    /**
     * Làm gì: Tạo tên thư mục kết hợp tên kho và tên nhánh dùng được trên máy.
     * Cách làm:
     * 1. Đổi ký tự không hợp lệ trong tên nhánh thành dấu gạch ngang.
     * 2. Gộp dấu thừa và chọn tên dự phòng nếu phần nhánh không còn chữ.
     * 3. Ghép tên kho và nhánh thành tên thư mục.
     */
    public static function buildBranchLabel(string $repo, string $branch): string
    {
        // Thay mọi ký tự cấm đặt tên tệp (/, \, :, *, ?, ", <, >, |, ký tự điều khiển) bằng '-'.
        $cleanBranch = preg_replace('/[\/\\\\:*?"<>|\x00-\x1f]+/', '-', trim($branch));
        $cleanBranch = is_string($cleanBranch) ? trim(preg_replace('/-+/', '-', $cleanBranch) ?? '', " .-\t\r\n") : '';
        if ($cleanBranch === '' || $cleanBranch === '.' || $cleanBranch === '..') {
            $cleanBranch = 'branch';
        }

        return $repo . '-' . $cleanBranch;
    }

}
