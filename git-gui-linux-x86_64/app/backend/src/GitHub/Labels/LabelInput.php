<?php
/**
 * Làm gì: Kiểm tra tên, mô tả và màu của nhãn trước khi gửi lên GitHub.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Labels;
use App\GitHub\GitHubException;

final class LabelInput
{
    /**
     * Làm gì: Kiểm tra một đoạn chữ trước khi gửi lên GitHub.
     * Cách làm:
     * 1. Kiểm tra chữ có đúng cách lưu ký tự có dấu và không chứa ký tự rỗng ẩn.
     * 2. Kiểm tra độ dài, đồng thời bắt buộc có nội dung nếu mục đó không được để trống.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function text(string $text, int $max, bool $required = false): string
    {
        // Đếm số ký tự Unicode thực (cờ u kiểm tra UTF-8 hợp lệ, cờ s cho phép đếm cả ký tự xuống dòng)
        $length = preg_match_all('/./us', $text);
        if ($length === false || $length > $max || str_contains($text, "\0") || ($required && trim($text) === '')) {
            throw new GitHubException('Văn bản không hợp lệ hoặc vượt giới hạn ' . $max . ' ký tự.', 400);
        }
        return $text;
    }

    /**
     * Làm gì: Kiểm tra tính hợp lệ của tên nhãn (Label): bắt buộc có nội dung, tối đa 50 ký tự và không chứa ký tự điều khiển (như xuống dòng, Tab, ESC...).
     * Cách làm:
     * 1. Gọi xác nhận chuỗi UTF-8 sạch, không rỗng, <= 50 ký tự.
     * 2. Chặn mọi ký tự điều khiển không in được (từ 0x00 đến 0x1F và 0x7F) để tránh lỗi hiển thị/URL.
     * 3. Trả lại tên.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function name(string $name): string
    {
        self::text($name, 50, true);
        // Cấm toàn bộ ký tự điều khiển ASCII (xuống dòng, tab, delete...) trong tên nhãn
        if (preg_match('/[\x00-\x1f\x7f]/', $name)) throw new GitHubException('Tên label không được chứa ký tự điều khiển.', 400);
        return $name;
    }

    /**
     * Làm gì: Kiểm tra tên, màu và mô tả của một nhãn.
     * Cách làm:
     * 1. Đọc các thông tin được cung cấp cho nhãn.
     * 2. Kiểm tra tên, mô tả và cách ghi màu.
     * 3. Gom các giá trị hợp lệ để gửi lên GitHub.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function payload(string $name, string $color, string $description): array
    {
        self::name($name);
        self::text($description, 100);
        // Chấp nhận cả dạng "#aabbcc" lẫn "aabbcc", nhưng GitHub API chỉ nhận 6 ký tự hex không có dấu '#'
        if (!preg_match('/\A#?([0-9a-f]{6})\z/i', $color, $match)) throw new GitHubException('Màu label phải gồm 6 ký tự hex.', 400);
        return ['name' => $name, 'color' => strtolower($match[1]), 'description' => $description];
    }

    /**
     * Làm gì: Thống nhất cách viết dữ liệu thô của một nhãn do GitHub API đưa ra kết quả thành cấu trúc sạch, an toàn cho giao diện hiển thị.
     * Cách làm:
     * 1. Kiểm tra bắt buộc phải có tên kiểu chuỗi; nếu thiếu báo lỗi 502.
     * 2. Kiểm tra color nếu đúng 6 ký tự hex thì đổi chữ thường, ngược lại dùng màu xám mặc định '6e7681' của GitHub; đảm bảo description luôn là chuỗi và quy đổi archived_at thành cờ đúng/sai archived.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function normalize(array $label): array
    {
        if (!is_string($label['name'] ?? null)) throw new GitHubException('GitHub trả về label thiếu tên.', 502);
        // Nếu màu từ API bị thiếu hoặc lỗi định dạng thì dùng màu xám mặc định '6e7681' để giao diện vẫn hiển thị đẹp
        return ['name' => $label['name'], 'color' => is_string($label['color'] ?? null) && preg_match('/\A[0-9a-f]{6}\z/i', $label['color']) ? strtolower($label['color']) : '6e7681',
            'description' => is_string($label['description'] ?? null) ? $label['description'] : '', 'archived' => !empty($label['archived_at'])];
    }
}
