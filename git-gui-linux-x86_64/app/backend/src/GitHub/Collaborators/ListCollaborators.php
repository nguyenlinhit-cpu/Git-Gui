<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này tổng hợp TOÀN BỘ THÔNG TIN CỘNG TÁC VIÊN của một repository trên GitHub để hiển thị lên màn hình quản lý Collaborators.
 * - Cụ thể, nó gom cả hai danh sách: (1) những người đã là thành viên chính thức (kèm cờ `canRemove` cho giao diện biết có nên hiện nút Xóa ở từng dòng hay không) và (2) những lời mời đang chờ chấp nhận, cùng trạng thái cho phép chỉnh sửa hay repo đã bị lưu trữ (archived).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi quản trị viên mở mục Collaborators của một repository trên GitHub.
 * - Gọi tới `CollaboratorRepository` để mở repo (kiểm tra quyền admin), tải danh sách thành viên (`members()`) và danh sách lời mời (`invitations()`).
 * - Gọi tới `CollaboratorInput::member()` để chuẩn hóa thông tin từng cộng tác viên.
 * - Sử dụng `App\GitHub\GitHubException` khi dữ liệu trả về từ GitHub không đúng định dạng (502).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở repository ở chế độ đọc nhưng vẫn yêu cầu quyền admin qua `CollaboratorRepository::open()`.
 * 2. Duyệt danh sách thành viên, chuẩn hóa dữ liệu và tính cờ `canRemove` (chỉ bật nếu repo không bị archived và thành viên đó không phải chủ repo hay chính mình).
 * 3. Duyệt danh sách lời mời đang chờ và trích xuất `id`, `login`, `avatarUrl`, `role`.
 * 4. Trả về gói dữ liệu đầy đủ (`members`, `invitations`, `canManage`, `archived`) cho frontend hiển thị.
 */
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class ListCollaborators
{
    /**
     * Chức năng: Khởi tạo dịch vụ liệt kê cộng tác viên và lời mời của repository GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `CollaboratorRepository` để lấy dữ liệu từ GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Collaborators\CollaboratorRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` để dùng trong hàm `run()`.
     */
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}

    /**
     * Chức năng: Tải và định dạng toàn bộ danh sách thành viên hiện tại cùng các lời mời đang chờ của repository.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     * - Đầu ra: Mảng gồm:
     *   + `members`: Danh sách cộng tác viên hiện tại (`login`, `avatarUrl`, `role`, `canRemove`).
     *   + `invitations`: Danh sách lời mời đang chờ (`id`, `login`, `avatarUrl`, `role`).
     *   + `canManage`: `true` nếu có thể thêm/gỡ (có quyền ghi và repo chưa bị archived).
     *   + `archived`: `true` nếu repository đang ở trạng thái lưu trữ chỉ đọc.
     * Gọi đến đâu:
     * - `CollaboratorRepository::open()`, `CollaboratorRepository::members()`, `CollaboratorRepository::invitations()`.
     * - `CollaboratorInput::member()` để định dạng từng thành viên.
     * - Ném `GitHubException` (502) nếu dữ liệu từ GitHub sai kiểu hoặc thiếu ID lời mời.
     * Cách hoạt động:
     * - Bước 1: Mở repository bằng `open($owner, $repo)` (đảm bảo người xem có quyền admin).
     * - Bước 2: Duyệt từng thành viên trong `members($scope)`, kiểm tra kiểu mảng rồi chuẩn hóa qua `CollaboratorInput::member()`.
     * - Bước 3: Tính `canRemove` cho từng người: chỉ cho phép gỡ khi repo còn mở ghi (`canWrite`), và người đó không phải tài khoản đang đăng nhập (`viewer`) cũng không phải chủ sở hữu repo.
     * - Bước 4: Duyệt từng lời mời trong `invitations($scope)`, xác minh `id >= 1`, rồi trích xuất an toàn thông tin người được mời (`login`, `avatarUrl`) và quyền (`permissions`, mặc định `'Unknown'`).
     * - Bước 5: Trả về đầy đủ `members`, `invitations`, `canManage` và `archived`.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $members = []; $invitations = [];
        // Duyệt và chuẩn hóa danh sách cộng tác viên hiện tại.
        foreach ($this->repository->members($scope) as $user) {
            if (!is_array($user)) throw new GitHubException('GitHub trả về cộng tác viên không hợp lệ.', 502);
            $member = CollaboratorInput::member($user);
            // Chỉ cho phép hiện nút gỡ nếu repo có quyền ghi và mục tiêu không phải chính mình hoặc chủ sở hữu repo.
            $member['canRemove'] = $scope['canWrite'] && strcasecmp($member['login'], $scope['viewer']) !== 0 && strcasecmp($member['login'], $scope['metadata']['owner']['login'] ?? $scope['owner']) !== 0;
            $members[] = $member;
        }
        // Duyệt và chuẩn hóa danh sách lời mời đang chờ người nhận chấp nhận.
        foreach ($this->repository->invitations($scope) as $invitation) {
            if (!is_int($invitation['id'] ?? null) || $invitation['id'] < 1) throw new GitHubException('GitHub trả về lời mời thiếu ID hợp lệ.', 502);
            $invitee = is_array($invitation['invitee'] ?? null) ? $invitation['invitee'] : [];
            $invitations[] = ['id' => $invitation['id'], 'login' => is_string($invitee['login'] ?? null) ? $invitee['login'] : '',
                'avatarUrl' => is_string($invitee['avatar_url'] ?? null) ? $invitee['avatar_url'] : '',
                'role' => is_string($invitation['permissions'] ?? null) ? $invitation['permissions'] : 'Unknown'];
        }
        return ['members' => $members, 'invitations' => $invitations, 'canManage' => $scope['canWrite'], 'archived' => !empty($scope['metadata']['archived'])];
    }
}
