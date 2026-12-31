<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ GỠ BỎ MỘT CỘNG TÁC VIÊN (REMOVE COLLABORATOR) ra khỏi repository trên GitHub.
 * - Trước khi gửi lệnh xóa, hệ thống luôn kiểm tra quyền quản trị, chặn việc gỡ chủ repo hoặc tự gỡ chính mình, và đối chiếu trong danh sách thành viên hiện tại để chắc chắn tài khoản đó vẫn đang là cộng tác viên trực tiếp của kho chứa.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi quản trị viên bấm nút gỡ một cộng tác viên trên giao diện GitHub.
 * - Gọi tới `CollaboratorInput::login()` và `CollaboratorInput::target()` để kiểm tra đầu vào và bảo vệ tài khoản đặc biệt.
 * - Gọi tới `CollaboratorRepository::open()`, `CollaboratorRepository::members()`, và `RepositoryAccess::write()` gửi `DELETE repos/{owner}/{repo}/collaborators/{login}`.
 * - Sử dụng `App\GitHub\GitHubException` khi không tìm thấy tài khoản trong danh sách cộng tác viên hiện tại (404).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Chuẩn hóa và kiểm tra định dạng username cần gỡ qua `CollaboratorInput::login()`.
 * 2. Mở repository ở chế độ ghi với quyền admin bắt buộc qua `CollaboratorRepository::open()`.
 * 3. Chặn nếu mục tiêu là chủ repo hoặc chính người đang đăng nhập qua `CollaboratorInput::target()`.
 * 4. Tìm đúng thành viên đó trong danh sách cộng tác viên trực tiếp (so sánh không phân biệt chữ hoa/thường); nếu thấy thì gửi lệnh `DELETE` dùng đúng chữ hoa/thường gốc từ GitHub rồi trả về `login`.
 * 5. Nếu không tìm thấy (ví dụ người đó đã rời khỏi repo trước đó), ném lỗi 404 nhắc người dùng tải lại danh sách.
 */
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class RemoveCollaborator
{
    /**
     * Chức năng: Khởi tạo dịch vụ gỡ cộng tác viên khỏi repository GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `CollaboratorRepository` dùng để giao tiếp với GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Collaborators\CollaboratorRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` để dùng trong hàm `run()`.
     */
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}

    /**
     * Chức năng: Xác minh quyền hạn và thực hiện gỡ tài khoản `$username` khỏi danh sách cộng tác viên trực tiếp của repository.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     *   + `$username`: Username của cộng tác viên cần gỡ.
     * - Đầu ra: Mảng `['login' => string]` chứa đúng username vừa gỡ thành công.
     * Gọi đến đâu:
     * - `CollaboratorInput::login()` để chuẩn hóa và kiểm tra username.
     * - `CollaboratorRepository::open()` (với `$write = true`) để xác minh quyền admin và trạng thái ghi.
     * - `CollaboratorInput::target()` để chặn gỡ chủ repo hoặc chính mình.
     * - `CollaboratorRepository::members()` để đối chiếu danh sách thành viên hiện tại.
     * - `RepositoryAccess::write()` gửi `DELETE repos/{owner}/{repo}/collaborators/{login}`.
     * - Ném `GitHubException` (404) nếu tài khoản không còn trong danh sách cộng tác viên.
     * Cách hoạt động:
     * - Bước 1: Làm sạch và kiểm tra hợp lệ username `$username`.
     * - Bước 2: Mở repository ở chế độ ghi với quyền admin bắt buộc.
     * - Bước 3: Kiểm tra không cho phép gỡ chủ sở hữu hoặc chính tài khoản đang đăng nhập.
     * - Bước 4: Duyệt danh sách cộng tác viên hiện tại; khi khớp (không phân biệt hoa/thường), dùng chính `$member['login']` chuẩn từ GitHub để gửi lệnh `DELETE` và trả về `['login' => $member['login']]`.
     * - Bước 5: Nếu duyệt hết mà không thấy, ném lỗi 404 báo tài khoản không còn trong danh sách.
     */
    public function run(string $owner, string $repo, string $username): array
    {
        $login = CollaboratorInput::login($username);
        $scope = $this->repository->open($owner, $repo, true);
        CollaboratorInput::target($scope, $login);
        // Đối chiếu trong danh sách thành viên hiện tại để đảm bảo chỉ gỡ người thực sự còn trong repo và lấy đúng dạng viết hoa/thường từ GitHub.
        foreach ($this->repository->members($scope) as $member) if (is_string($member['login'] ?? null) && strcasecmp($member['login'], $login) === 0) {
            $this->repository->access->write($scope, 'collaborators/' . rawurlencode($member['login']), 'DELETE');
            return ['login' => $member['login']];
        }
        throw new GitHubException('Tài khoản không còn trong danh sách Collaborators. Hãy tải lại danh sách.', 404);
    }
}
