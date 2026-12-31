<?php
/**
 * Làm gì: Kiểm tra tên tài khoản và người được chọn trước khi thay đổi quyền cộng tác.
 * Dùng đến:
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class CollaboratorInput
{
    /**
     * Làm gì: Làm sạch và kiểm tra tính hợp lệ của username GitHub do người dùng nhập vào.
     * Cách làm:
     * 1. Cắt khoảng trắng hai đầu.
     * 2. Nếu người dùng gõ kèm ký tự @ ở đầu (kiểu @username), tự động bỏ dấu @ đầu tiên.
     * 3. Kiểm tra bằng regex: phải bắt đầu bằng chữ cái hoặc số, theo sau tối đa 99 ký tự gồm chữ, số, gạch dưới _ hoặc gạch ngang - (từ chối email chứa @ ở giữa, URL chứa / hay khoảng trắng).
     * 4. Đưa ra kết quả chuỗi username đã thống nhất cách viết.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function login(string $login): string
    {
        $login = trim($login);
        // Cho phép người dùng gõ kiểu "@username" bằng cách gỡ bỏ một dấu '@' ở đầu chuỗi.
        if (str_starts_with($login, '@')) $login = substr($login, 1);
        // Xác thực username chỉ gồm chữ, số, '_', '-' (từ 1 đến 100 ký tự), loại bỏ email hoặc link URL.
        if (!preg_match('/\A[a-z0-9][a-z0-9_-]{0,99}\z/i', $login)) throw new GitHubException('Nhập username GitHub hợp lệ, không phải email hoặc URL.', 400);
        return $login;
    }

    /**
     * Làm gì: Kiểm tra bảo vệ để ngăn chặn việc tự thêm hoặc gỡ chủ sở hữu kho hay chính người đang đăng nhập quản trị.
     */
    public static function target(array $scope, string $login): void
    {
        // Bảo vệ chủ repository: không cho thêm/gỡ hoặc thay đổi quyền chủ sở hữu qua màn hình cộng tác viên.
        if (strcasecmp($login, $scope['metadata']['owner']['login'] ?? $scope['owner']) === 0) throw new GitHubException('Không thể thay đổi quyền chủ repository ở đây.', 403);
        // Bảo vệ chính người đang đăng nhập để tránh vô tình tự gỡ quyền quản trị của bản thân.
        if (strcasecmp($login, $scope['viewer']) === 0) throw new GitHubException('Không thể thêm/gỡ chính tài khoản đang quản trị repository.', 403);
    }

    /**
     * Làm gì: Thống nhất cách viết thông tin người cộng tác nhận từ GitHub.
     * Cách làm:
     * 1. Kiểm tra tên tài khoản và lấy tên quyền nếu có.
     * 2. Nếu chưa có tên quyền, xác định từ các quyền được bật.
     * 3. Gom tên tài khoản, ảnh đại diện và quyền để giao diện hiển thị.
     * Dùng đến:
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     */
    public static function member(array $user): array
    {
        if (!is_string($user['login'] ?? null) || $user['login'] === '') throw new GitHubException('GitHub trả về cộng tác viên thiếu username.', 502);
        $role = is_string($user['role_name'] ?? null) ? $user['role_name'] : '';
        // Nếu GitHub không trả sẵn role_name, suy ra vai trò cao nhất theo thứ tự ưu tiên từ Admin xuống Read.
        if ($role === '') foreach (['admin' => 'Admin', 'maintain' => 'Maintain', 'push' => 'Write', 'triage' => 'Triage', 'pull' => 'Read'] as $key => $label) if (!empty($user['permissions'][$key])) {$role = $label;break;}
        return ['login' => $user['login'], 'avatarUrl' => is_string($user['avatar_url'] ?? null) ? $user['avatar_url'] : '', 'role' => $role ?: 'Unknown'];
    }
}
