<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này đóng vai trò như "người kiểm định và đóng gói thông tin commit"
 *   (bản ghi lưu thay đổi mã nguồn trên GitHub).
 * - Thay vì để mỗi nơi tự kiểm tra mã định danh SHA và tự bóc tách dữ liệu thô
 *   từ GitHub, file này gom chung thành 2 hàm dùng lại để đảm bảo dữ liệu commit
 *   luôn sạch, chuẩn và đồng nhất trước khi gửi ra giao diện người dùng.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: các lớp xử lý lịch sử commit như `ListCommits`, `GetCommit`,
 *   `GetCommitChecks` (thuộc `App\GitHub\History`).
 * - Gọi tới: lớp ngoại lệ `App\GitHub\GitHubException` khi dữ liệu sai định dạng.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `sha()` kiểm tra chuỗi mã SHA đầu vào có đúng chuẩn 40 ký tự (SHA-1) hoặc
 *    64 ký tự (SHA-256) hệ thập lục phân hay không.
 * 2. `normalize()` nhận dữ liệu thô GitHub trả về, kiểm tra các trường bắt buộc
 *    (`sha`, `commit.message`) rồi rút gọn thành mảng sạch gồm tác giả, ngày,
 *    trạng thái xác thực chữ ký...
 * ============================================================================
 */
namespace App\GitHub\History;
use App\GitHub\GitHubException;

final class CommitData
{
    /**
     * Chức năng:
     * - Kiểm tra tính hợp lệ của mã định danh commit (SHA) trước khi đem đi gọi API GitHub.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$sha` (chuỗi mã định danh commit do người dùng hoặc hệ thống truyền vào).
     * - Đầu ra: Trả lại đúng chuỗi `$sha` nếu hợp lệ; nếu sai sẽ ném lỗi `GitHubException` (mã 400).
     *
     * Gọi đến đâu:
     * - Gọi hàm PHP `preg_match()` để đối chiếu định dạng.
     * - Ném `App\GitHub\GitHubException` khi mã SHA không hợp lệ.
     *
     * Cách hoạt động:
     * - Bước 1: Dùng biểu thức chính quy kiểm tra `$sha` có gồm chính xác 40 hoặc 64 ký tự
     *   thuộc bảng chữ số thập lục phân (0-9, a-f, không phân biệt hoa thường) hay không.
     * - Bước 2: Nếu không khớp, chặn ngay và báo lỗi 400 để tránh ghép chuỗi lạ vào URL API.
     * - Bước 3: Nếu hợp lệ, trả về chính `$sha`.
     */
    public static function sha(string $sha): string
    {
        // Biểu thức chính quy chỉ cho phép đúng 40 ký tự (SHA-1) hoặc 64 ký tự (SHA-256) hệ hexa
        if (!preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $sha)) throw new GitHubException('SHA commit không hợp lệ.', 400);
        return $sha;
    }

    /**
     * Chức năng:
     * - Chuẩn hóa dữ liệu thô của một commit do GitHub API trả về thành cấu trúc gọn gàng,
     *   thống nhất để giao diện hiển thị dễ dàng (tên tác giả, ảnh đại diện, ngày giờ, trạng thái ký...).
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$item` (dữ liệu thô từ JSON của GitHub API, kiểu `mixed`).
     * - Đầu ra: Mảng kết hợp (associative array) gồm các khóa cố định: `sha`, `message`,
     *   `author`, `login`, `avatarUrl`, `committer`, `date`, `verified`, `verificationReason`.
     *   Nếu thiếu trường bắt buộc thì ném `GitHubException` (mã 502).
     *
     * Gọi đến đâu:
     * - Dùng các hàm kiểm tra kiểu dữ liệu có sẵn của PHP (`is_array`, `is_string`, `preg_match`).
     * - Ném `App\GitHub\GitHubException` nếu dữ liệu từ GitHub bị hỏng hoặc thiếu trường thiết yếu.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$item` phải là mảng, có `sha` đúng định dạng 40/64 ký tự hexa và có
     *   `commit.message` dạng chuỗi; nếu thiếu thì báo lỗi 502 (dữ liệu từ GitHub không hợp lệ).
     * - Bước 2: Lấy hai nhánh phụ `commit.author` (tác giả viết code) và `commit.committer`
     *   (người ghi nhận commit), mặc định là mảng rỗng nếu thiếu.
     * - Bước 3: Trích xuất từng trường an toàn (nếu thiếu thì gán chuỗi rỗng hoặc giá trị mặc định);
     *   riêng ngày `date` ưu tiên lấy ngày của committer, nếu không có mới lấy ngày của author.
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
