<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này là bộ "kiểm duyệt và chuẩn hóa dữ liệu" dùng chung cho toàn bộ chức năng quản lý cộng tác viên (Collaborators).
 * - Nó giúp đảm bảo 3 việc quan trọng: username người dùng gõ vào đúng định dạng GitHub, không cho phép tự thêm/gỡ chủ repo hoặc chính bản thân mình, và biến đổi dữ liệu thô từ GitHub thành định dạng gọn gàng (username, ảnh đại diện, vai trò) cho giao diện hiển thị.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi bởi `AddCollaborator`, `RemoveCollaborator` và `ListCollaborators` trong cùng namespace `App\GitHub\Collaborators`.
 * - Chỉ sử dụng các hàm xử lý chuỗi/regex chuẩn của PHP và ném `App\GitHub\GitHubException` khi dữ liệu sai quy tắc hoặc vi phạm quy định bảo vệ tài khoản.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `login()` cắt bỏ khoảng trắng, gỡ dấu `@` ở đầu (nếu có) và kiểm tra username chỉ gồm ký tự hợp lệ của GitHub.
 * 2. `target()` chặn mọi thao tác thêm/gỡ nhắm vào chủ sở hữu repo hoặc chính tài khoản đang đăng nhập quản trị.
 * 3. `member()` trích xuất `login`, `avatarUrl` và xác định vai trò (`role`) từ dữ liệu thô của GitHub API (ưu tiên `role_name`, nếu thiếu thì tự suy luận từ mảng `permissions`).
 */
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class CollaboratorInput
{
    /**
     * Chức năng: Làm sạch và kiểm tra tính hợp lệ của username GitHub do người dùng nhập vào.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$login` - chuỗi người dùng nhập (ví dụ: `" @octocat "` hoặc `"octocat"`).
     * - Đầu ra: Chuỗi username sạch (đã bỏ khoảng trắng và dấu `@` đầu); ném `GitHubException` (400) nếu không đúng định dạng username.
     * Gọi đến đâu: Ném `App\GitHub\GitHubException` khi dữ liệu đầu vào không khớp mẫu username hợp lệ.
     * Cách hoạt động:
     * - Bước 1: Cắt khoảng trắng hai đầu bằng `trim()`.
     * - Bước 2: Nếu người dùng gõ kèm ký tự `@` ở đầu (kiểu `@username`), tự động bỏ dấu `@` đầu tiên.
     * - Bước 3: Kiểm tra bằng regex: phải bắt đầu bằng chữ cái hoặc số, theo sau tối đa 99 ký tự gồm chữ, số, gạch dưới `_` hoặc gạch ngang `-` (từ chối email chứa `@` ở giữa, URL chứa `/` hay khoảng trắng).
     * - Bước 4: Trả về chuỗi username đã chuẩn hóa.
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
     * Chức năng: Kiểm tra bảo vệ để ngăn chặn việc tự thêm hoặc gỡ chủ sở hữu repository hay chính người đang đăng nhập quản trị.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$scope`: Ngữ cảnh repository đã mở (chứa thông tin chủ sở hữu `metadata.owner.login` / `owner` và tài khoản đang đăng nhập `viewer`).
     *   + `$login`: Username mục tiêu đã được chuẩn hóa qua `login()`.
     * - Đầu ra: Không trả về giá trị (`void`); ném `GitHubException` (403) nếu `$login` trùng chủ sở hữu hoặc trùng người đang thao tác.
     * Gọi đến đâu: Ném `App\GitHub\GitHubException` khi vi phạm quy tắc bảo vệ.
     * Cách hoạt động:
     * - Bước 1: So sánh không phân biệt hoa/thường (`strcasecmp`) giữa `$login` và chủ sở hữu repository; nếu trùng, chặn với lỗi 403.
     * - Bước 2: So sánh `$login` với `$scope['viewer']` (chính tài khoản đang đăng nhập); nếu trùng, chặn với lỗi 403 để tránh tự khóa quyền quản trị của chính mình.
     */
    public static function target(array $scope, string $login): void
    {
        // Bảo vệ chủ repository: không cho thêm/gỡ hoặc thay đổi quyền chủ sở hữu qua màn hình cộng tác viên.
        if (strcasecmp($login, $scope['metadata']['owner']['login'] ?? $scope['owner']) === 0) throw new GitHubException('Không thể thay đổi quyền chủ repository ở đây.', 403);
        // Bảo vệ chính người đang đăng nhập để tránh vô tình tự gỡ quyền quản trị của bản thân.
        if (strcasecmp($login, $scope['viewer']) === 0) throw new GitHubException('Không thể thêm/gỡ chính tài khoản đang quản trị repository.', 403);
    }

    /**
     * Chức năng: Chuyển đổi dữ liệu thô của một cộng tác viên do GitHub trả về sang cấu trúc chuẩn, gọn gàng cho giao diện hiển thị.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$user` - mảng dữ liệu thành viên thô từ GitHub API (`login`, `avatar_url`, `role_name`, `permissions`).
     * - Đầu ra: Mảng chuẩn hóa gồm `['login' => string, 'avatarUrl' => string, 'role' => string]`; ném `GitHubException` (502) nếu thiếu `login`.
     * Gọi đến đâu: Ném `App\GitHub\GitHubException` nếu dữ liệu từ GitHub thiếu username.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra bắt buộc `$user['login']` phải là chuỗi không rỗng; nếu thiếu thì báo lỗi 502.
     * - Bước 2: Ưu tiên đọc tên vai trò trực tiếp từ trường `role_name` của GitHub.
     * - Bước 3: Nếu `role_name` trống, tự động suy luận quyền cao nhất theo thứ tự ưu tiên từ cao xuống thấp (`admin` -> `maintain` -> `push` -> `triage` -> `pull`) dựa trên mảng `permissions`.
     * - Bước 4: Trả về mảng chứa `login`, `avatarUrl` (mặc định chuỗi rỗng nếu không có) và `role` (mặc định `'Unknown'` nếu không xác định được).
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
