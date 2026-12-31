<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này là bộ kiểm tra dữ liệu đầu vào (validator) chuyên dụng cho tính năng FORK REPOSITORY trên GitHub.
 * - Trước khi gửi bất kỳ yêu cầu nào lên GitHub, 3 hàm tĩnh trong file sẽ kiểm tra chặt chẽ tài khoản đích (`login`), tên repository mới (`name`) và phần mô tả (`description`) để đảm bảo đúng chuẩn giới hạn của GitHub và ngăn dữ liệu lỗi/độc hại.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi bởi `CreateFork`, `GetForkStatus`, và `ForkRepository` (trong `destinations()`).
 * - Chỉ sử dụng các hàm xử lý chuỗi/regex chuẩn của PHP và ném `App\GitHub\GitHubException` (mã 400) khi dữ liệu không đạt yêu cầu.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `login()` xác thực username tài khoản/tổ chức đích (1–39 ký tự chữ/số/gạch ngang, bắt đầu bằng chữ hoặc số).
 * 2. `name()` cắt khoảng trắng, xác thực tên fork (1–100 ký tự chữ ASCII, số, `.`, `-`, `_` và cấm `.` hay `..`).
 * 3. `description()` đếm chính xác số ký tự UTF-8 (hỗ trợ tiếng Việt/emoji, tối đa 350 ký tự), cấm ký tự điều khiển ẩn và cắt khoảng trắng hai đầu.
 */
namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class ForkInput
{
    /**
     * Chức năng: Kiểm tra username tài khoản cá nhân hoặc tổ chức đích muốn nhận bản fork có hợp lệ theo chuẩn GitHub không.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$value` - tên tài khoản hoặc tổ chức đích.
     * - Đầu ra: Trả lại nguyên chuỗi `$value` nếu hợp lệ; ném `GitHubException` (400) nếu không khớp chuẩn.
     * Gọi đến đâu: Ném `App\GitHub\GitHubException` khi định dạng username sai.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra bằng regex `\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z` (bắt đầu bằng chữ cái ASCII hoặc chữ số, tổng chiều dài 1–39 ký tự, phần sau chỉ gồm chữ, số hoặc dấu `-`).
     * - Bước 2: Trả về `$value` nếu hợp lệ.
     */
    public static function login(string $value): string
    {
        // Chuẩn username/organization của GitHub: 1 đến 39 ký tự, bắt đầu bằng chữ hoặc số, chỉ chứa chữ ASCII, số và dấu '-'.
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $value)) throw new GitHubException('Tài khoản đích của fork không hợp lệ.', 400);
        return $value;
    }

    /**
     * Chức năng: Chuẩn hóa và kiểm tra tên repository mới cho bản fork.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$value` - tên repository fork do người dùng nhập.
     * - Đầu ra: Tên repository đã cắt khoảng trắng hai đầu nếu hợp lệ; ném `GitHubException` (400) nếu tên rỗng, quá dài, chứa ký tự lạ hoặc là `.` / `..`.
     * Gọi đến đâu: Ném `App\GitHub\GitHubException` khi tên fork không hợp lệ.
     * Cách hoạt động:
     * - Bước 1: Cắt khoảng trắng dư ở đầu và cuối bằng `trim()`.
     * - Bước 2: Kiểm tra độ dài 1–100 ký tự, chỉ gồm chữ ASCII, số, `_`, `.`, `-`, đồng thời từ chối hai tên đặc biệt nguy hiểm cho đường dẫn là `.` và `..`.
     * - Bước 3: Trả về tên đã chuẩn hóa.
     */
    public static function name(string $value): string
    {
        $value = trim($value);
        // Tên repo GitHub chỉ nhận 1..100 ký tự ASCII [A-Za-z0-9_.-] và không được trùng '.' hoặc '..'.
        if (!preg_match('/\A[A-Za-z0-9_.-]{1,100}\z/', $value) || in_array($value, ['.', '..'], true)) throw new GitHubException('Tên fork phải có 1–100 ký tự: chữ ASCII, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        return $value;
    }

    /**
     * Chức năng: Kiểm tra và chuẩn hóa chuỗi mô tả (description) của repository fork theo đúng giới hạn của GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$value` - nội dung mô tả người dùng nhập (có thể là chuỗi rỗng hoặc chứa tiếng Việt/Unicode).
     * - Đầu ra: Chuỗi mô tả đã cắt khoảng trắng hai đầu nếu hợp lệ; ném `GitHubException` (400) nếu không phải UTF-8 hợp lệ, vượt quá 350 ký tự hoặc chứa ký tự điều khiển ẩn.
     * Gọi đến đâu: Ném `App\GitHub\GitHubException` khi mô tả vi phạm quy định.
     * Cách hoạt động:
     * - Bước 1: Dùng `preg_match_all('/./us', $value)` để vừa kiểm tra chuỗi có phải UTF-8 hợp lệ hay không (trả `false` nếu lỗi mã hóa), vừa đếm chính xác số ký tự (kể cả ký tự có dấu tiếng Việt và xuống dòng).
     * - Bước 2: Chặn nếu độ dài > 350 ký tự hoặc chứa các ký tự điều khiển ASCII (`\x00-\x08`, `\x0b`, `\x0c`, `\x0e-\x1f`, `\x7f` — vẫn cho phép tab `\x09`, xuống dòng `\x0a` và `\x0d`).
     * - Bước 3: Cắt khoảng trắng thừa hai đầu bằng `trim()` và trả về.
     */
    public static function description(string $value): string
    {
        // Đếm số ký tự theo chuẩn UTF-8 (cờ 'u' xác thực UTF-8, cờ 's' cho phép '.' khớp cả ký tự xuống dòng).
        $length = preg_match_all('/./us', $value);
        // Cấm chuỗi lỗi UTF-8, quá 350 ký tự hoặc chứa ký tự điều khiển không hợp lệ (vẫn cho phép tab/xuống dòng).
        if ($length === false || $length > 350 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) throw new GitHubException('Mô tả fork phải là UTF-8, tối đa 350 ký tự và không chứa ký tự điều khiển.', 400);
        return trim($value);
    }
}
