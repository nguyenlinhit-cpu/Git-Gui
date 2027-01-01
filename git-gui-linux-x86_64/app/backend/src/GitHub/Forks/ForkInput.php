<?php
/**
 * Làm gì: Kiểm tra tên tài khoản, tên kho mới và phần mô tả khi tạo bản sao kho.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class ForkInput
{
    /**
     * Làm gì: Kiểm tra username tài khoản cá nhân hoặc tổ chức đích muốn nhận bản fork có hợp lệ theo chuẩn GitHub không.
     */
    public static function login(string $value): string
    {
        // Chuẩn username/organization của GitHub: 1 đến 39 ký tự, bắt đầu bằng chữ hoặc số, chỉ chứa chữ ASCII, số và dấu '-'.
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $value)) throw new GitHubException('Tài khoản đích của fork không hợp lệ.', 400);
        return $value;
    }

    /**
     * Làm gì: Thống nhất cách viết và kiểm tra tên kho mới cho bản fork.
     * Cách làm:
     * 1. Cắt khoảng trắng dư ở đầu và cuối.
     * 2. Kiểm tra độ dài 1–100 ký tự, chỉ gồm chữ ASCII, số, _,., -, đồng thời từ chối hai tên đặc biệt nguy hiểm cho đường dẫn là. và.
     * 3. Đưa ra kết quả tên đã thống nhất cách viết.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function name(string $value): string
    {
        $value = trim($value);
        // Tên repo GitHub chỉ nhận 1..100 ký tự ASCII [A-Za-z0-9_.-] và không được trùng '.' hoặc '..'.
        if (!preg_match('/\A[A-Za-z0-9_.-]{1,100}\z/', $value) || in_array($value, ['.', '..'], true)) throw new GitHubException('Tên fork phải có 1–100 ký tự: chữ ASCII, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        return $value;
    }

    /**
     * Làm gì: Kiểm tra và thống nhất cách viết chuỗi mô tả (description) của kho fork theo đúng giới hạn của GitHub.
     * Cách làm:
     * 1. Dùng để vừa kiểm tra chuỗi có phải UTF-8 hợp lệ hay không (trả sai nếu lỗi mã hóa), vừa đếm chính xác số ký tự (kể cả ký tự có dấu tiếng Việt và xuống dòng).
     * 2. Chặn nếu độ dài > 350 ký tự hoặc chứa các ký tự điều khiển ASCII (\x00-\x08, \x0b, \x0c, \x0e-\x1f, \x7f — vẫn cho phép tab \x09, xuống dòng \x0a và \x0d).
     * 3. Cắt khoảng trắng thừa hai đầu bằng và đưa ra kết quả.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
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
