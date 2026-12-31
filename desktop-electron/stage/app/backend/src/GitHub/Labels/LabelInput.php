<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này là "bộ kiểm duyệt và chuẩn hóa dữ liệu" dùng chung cho Nhãn (Label)
 *   và nhiều trường văn bản trong toàn bộ module Issues/Labels (tiêu đề, mô tả,
 *   bình luận, từ khóa tìm kiếm, tên nhãn, mã màu hex...).
 * - Giống như nhân viên kiểm soát chất lượng ở cửa vào và cửa ra: đầu vào sai
 *   độ dài/ký tự lạ sẽ bị chặn ngay bằng lỗi 400; dữ liệu thô từ GitHub trả về
 *   sẽ được dọn gọn về cấu trúc sạch nhất quán.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `CreateLabel`, `UpdateLabel`, `DeleteLabel`, `ListLabels`,
 *   `IssueRepository`, `ListIssues`, `GetIssueOptions`, `PreviewMarkdown`,
 *   `CreateIssueComment`.
 * - Gọi tới: các hàm xử lý chuỗi/regex có sẵn của PHP và ném `App\GitHub\GitHubException`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `text()`: đếm chính xác số ký tự Unicode (UTF-8), chặn byte null `\0` và
 *    kiểm tra độ dài tối đa / bắt buộc không rỗng.
 * 2. `name()`: kiểm tra tên nhãn (bắt buộc, tối đa 50 ký tự, cấm ký tự điều khiển).
 * 3. `payload()`: kiểm tra trọn bộ (tên, mô tả <= 100 ký tự, mã màu 6 ký tự hex)
 *    để sẵn sàng gửi lên GitHub API.
 * 4. `normalize()`: chuẩn hóa đối tượng nhãn thô từ GitHub (tự gán màu xám mặc định
 *    `6e7681` nếu thiếu/sai màu, tách cờ `archived`).
 * ============================================================================
 */
namespace App\GitHub\Labels;
use App\GitHub\GitHubException;

final class LabelInput
{
    /**
     * Chức năng:
     * - Kiểm tra tính hợp lệ của một chuỗi văn bản Unicode (đúng UTF-8, không vượt quá
     *   `$max` ký tự, không chứa byte rỗng `\0`, và không toàn khoảng trắng nếu bắt buộc).
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$text`: chuỗi văn bản cần kiểm tra.
     *   + `$max`: số ký tự Unicode tối đa cho phép.
     *   + `$required`: `true` nếu bắt buộc phải có nội dung sau khi cắt khoảng trắng (mặc định `false`).
     * - Đầu ra: Trả lại đúng chuỗi `$text` nếu hợp lệ; ném `GitHubException` (400) nếu vi phạm.
     *
     * Gọi đến đâu:
     * - Gọi hàm PHP `preg_match_all('/./us', ...)` để đếm số ký tự Unicode chuẩn xác (hỗ trợ tiếng Việt, emoji).
     * - Ném `App\GitHub\GitHubException` khi dữ liệu không hợp lệ.
     *
     * Cách hoạt động:
     * - Bước 1: Dùng regex `/./us` (cờ `u` = UTF-8, cờ `s` = dấu chấm khớp cả xuống dòng) để đếm
     *   số ký tự thực tế; nếu chuỗi hỏng mã UTF-8 thì `preg_match_all` trả về `false`.
     * - Bước 2: Nếu hỏng UTF-8, dài hơn `$max`, có chứa ký tự null `\0`, hoặc `$required = true`
     *   nhưng sau `trim()` bị rỗng thì ném lỗi 400.
     * - Bước 3: Hợp lệ thì trả về `$text`.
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
     * Chức năng:
     * - Kiểm tra tính hợp lệ của tên nhãn (Label): bắt buộc có nội dung, tối đa 50 ký tự
     *   và không chứa ký tự điều khiển (như xuống dòng, Tab, ESC...).
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$name` (chuỗi tên nhãn).
     * - Đầu ra: Trả về `$name` nếu hợp lệ; ném `GitHubException` (400) nếu sai.
     *
     * Gọi đến đâu:
     * - Gọi `self::text($name, 50, true)` để kiểm tra độ dài và không rỗng.
     * - Gọi `preg_match()` kiểm tra ký tự điều khiển ASCII (`\x00-\x1f`, `\x7f`).
     * - Ném `App\GitHub\GitHubException` khi chứa ký tự điều khiển.
     *
     * Cách hoạt động:
     * - Bước 1: Gọi `self::text($name, 50, true)` xác nhận chuỗi UTF-8 sạch, không rỗng, <= 50 ký tự.
     * - Bước 2: Chặn mọi ký tự điều khiển không in được (từ 0x00 đến 0x1F và 0x7F) để tránh lỗi hiển thị/URL.
     * - Bước 3: Trả lại `$name`.
     */
    public static function name(string $name): string
    {
        self::text($name, 50, true);
        // Cấm toàn bộ ký tự điều khiển ASCII (xuống dòng, tab, delete...) trong tên nhãn
        if (preg_match('/[\x00-\x1f\x7f]/', $name)) throw new GitHubException('Tên label không được chứa ký tự điều khiển.', 400);
        return $name;
    }

    /**
     * Chức năng:
     * - Kiểm tra và đóng gói bộ 3 thông tin (`name`, `color`, `description`) của nhãn
     *   thành dữ liệu chuẩn sẵn sàng gửi lên GitHub API khi tạo hoặc sửa nhãn.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$name`: tên nhãn (bắt buộc, <= 50 ký tự).
     *   + `$color`: mã màu hex 6 ký tự (có thể kèm `#` ở đầu hoặc không, ví dụ `#ff00aa` hay `ff00aa`).
     *   + `$description`: mô tả nhãn (tùy chọn, <= 100 ký tự).
     * - Đầu ra: Mảng `['name' => ..., 'color' => ..., 'description' => ...]` trong đó `color`
     *   đã được bỏ dấu `#` và chuyển về chữ thường đúng chuẩn GitHub API yêu cầu.
     *
     * Gọi đến đâu:
     * - Gọi `self::name($name)` và `self::text($description, 100)`.
     * - Gọi `preg_match()` kiểm tra mã màu hex 6 ký tự.
     * - Ném `App\GitHub\GitHubException` (400) nếu mã màu sai định dạng.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên nhãn qua `self::name()` và mô tả (tối đa 100 ký tự) qua `self::text()`.
     * - Bước 2: Đối chiếu `$color` phải là 6 chữ số thập lục phân (cho phép có dấu `#` phía trước).
     * - Bước 3: Tách phần 6 ký tự màu (không dấu `#`), đổi sang chữ thường rồi trả về mảng payload.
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
     * Chức năng:
     * - Chuẩn hóa dữ liệu thô của một nhãn do GitHub API trả về thành cấu trúc sạch,
     *   an toàn cho giao diện hiển thị.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$label` (mảng dữ liệu thô từ JSON của GitHub API).
     * - Đầu ra: Mảng gồm 4 khóa cố định: `name`, `color` (6 ký tự hex chữ thường, mặc định
     *   `'6e7681'` nếu thiếu/sai), `description` (chuỗi), `archived` (boolean).
     *
     * Gọi đến đâu:
     * - Dùng các hàm kiểm tra PHP (`is_string`, `preg_match`, `strtolower`).
     * - Ném `App\GitHub\GitHubException` (502) nếu dữ liệu từ GitHub thiếu trường `name`.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra bắt buộc phải có `name` kiểu chuỗi; nếu thiếu báo lỗi 502.
     * - Bước 2: Kiểm tra `color` nếu đúng 6 ký tự hex thì đổi chữ thường, ngược lại dùng màu xám
     *   mặc định `'6e7681'` của GitHub; đảm bảo `description` luôn là chuỗi và quy đổi `archived_at`
     *   thành cờ đúng/sai `archived`.
     */
    public static function normalize(array $label): array
    {
        if (!is_string($label['name'] ?? null)) throw new GitHubException('GitHub trả về label thiếu tên.', 502);
        // Nếu màu từ API bị thiếu hoặc lỗi định dạng thì dùng màu xám mặc định '6e7681' để giao diện vẫn hiển thị đẹp
        return ['name' => $label['name'], 'color' => is_string($label['color'] ?? null) && preg_match('/\A[0-9a-f]{6}\z/i', $label['color']) ? strtolower($label['color']) : '6e7681',
            'description' => is_string($label['description'] ?? null) ? $label['description'] : '', 'archived' => !empty($label['archived_at'])];
    }
}
