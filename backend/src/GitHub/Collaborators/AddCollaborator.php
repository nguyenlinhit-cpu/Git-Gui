<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ THÊM / MỜI MỘT CỘNG TÁC VIÊN (COLLABORATOR) vào repository trên GitHub với quyền ghi mã (`push`).
 * - Giống như việc chủ nhà cấp chìa khóa hoặc gửi thư mời cho một đồng đội mới: trước khi gửi mời, hệ thống luôn kiểm tra xem người đó có phải chủ repo/chính mình không, đã là thành viên hay đang có lời mời chờ duyệt chưa để tránh ghi đè quyền hoặc tạo lời mời trùng lặp.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi quản trị viên nhập username và bấm thêm cộng tác viên trên giao diện GitHub.
 * - Gọi tới `CollaboratorInput` để chuẩn hóa username và kiểm tra đối tượng hợp lệ.
 * - Gọi tới `CollaboratorRepository` để xác nhận quyền admin, đọc danh sách thành viên hiện tại, danh sách lời mời đang chờ, và gọi `RepositoryAccess::write()` gửi `PUT repos/{owner}/{repo}/collaborators/{login}`.
 * - Sử dụng `App\GitHub\GitHubException` khi phát hiện xung đột (409) hoặc phản hồi bất thường từ GitHub (502).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Chuẩn hóa và kiểm tra định dạng username người được mời qua `CollaboratorInput::login()`.
 * 2. Mở repository với yêu cầu quyền admin + quyền ghi qua `CollaboratorRepository::open()`.
 * 3. Chặn việc tự thêm chính mình hoặc chủ sở hữu repo qua `CollaboratorInput::target()`.
 * 4. Kiểm tra danh sách thành viên hiện tại và lời mời đang chờ; nếu đã tồn tại thì dừng và báo lỗi 409 (không ghi đè quyền đang có).
 * 5. Gửi lệnh `PUT` thêm cộng tác viên với quyền `push`. Nếu GitHub trả 204 là đã kích hoạt ngay (`active`), nếu trả 201 thì kiểm tra kỹ dữ liệu lời mời trả về rồi báo trạng thái đang chờ chấp nhận (`pending`).
 */
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class AddCollaborator
{
    /**
     * Chức năng: Khởi tạo dịch vụ thêm/mời cộng tác viên vào repository GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `CollaboratorRepository` để truy cập dữ liệu cộng tác viên (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Collaborators\CollaboratorRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` để tái sử dụng trong hàm `run()`.
     */
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}

    /**
     * Chức năng: Kiểm tra điều kiện an toàn và gửi yêu cầu thêm/mời tài khoản `$username` làm cộng tác viên (quyền `push`) cho repository.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     *   + `$username`: Username GitHub của người cần mời (có thể kèm ký tự `@` ở đầu).
     * - Đầu ra: Mảng `['login' => string, 'state' => 'active'|'pending']`:
     *   + `state = 'active'` nếu tài khoản được thêm trực tiếp ngay lập tức (HTTP 204).
     *   + `state = 'pending'` nếu GitHub đã gửi lời mời chờ người đó chấp nhận (HTTP 201).
     * Gọi đến đâu:
     * - `CollaboratorInput::login()` để làm sạch và kiểm tra username.
     * - `CollaboratorRepository::open()` (với `$write = true`) để xác minh quyền admin và repo chưa bị archived.
     * - `CollaboratorInput::target()` để chặn thao tác lên chủ repo hoặc chính tài khoản đang đăng nhập.
     * - `CollaboratorRepository::members()` và `CollaboratorRepository::invitations()` để kiểm tra trùng lặp.
     * - `RepositoryAccess::write()` gửi `PUT repos/{owner}/{repo}/collaborators/{login}` với `['permission' => 'push']`.
     * - Ném `GitHubException` (409 nếu đã tồn tại/đang có lời mời, 502 nếu phản hồi tạo lời mời từ GitHub sai cấu trúc).
     * Cách hoạt động:
     * - Bước 1: Làm sạch và kiểm tra hợp lệ username đầu vào.
     * - Bước 2: Mở repository ở chế độ ghi với kiểm tra quyền admin bắt buộc.
     * - Bước 3: Kiểm tra không cho phép tự thêm chính mình hoặc chủ sở hữu repository.
     * - Bước 4: Duyệt toàn bộ thành viên hiện có (so sánh không phân biệt hoa/thường bằng `strcasecmp`); nếu đã có mặt thì ném lỗi 409 để không vô tình hạ/đổi quyền hiện tại của họ.
     * - Bước 5: Duyệt toàn bộ lời mời đang chờ; nếu đã có lời mời cho tài khoản này thì ném lỗi 409.
     * - Bước 6: Gửi lệnh `PUT collaborators/{login}` với quyền `push` lên GitHub.
     * - Bước 7: Nếu GitHub trả HTTP 204 -> trả về trạng thái `active`. Ngược lại, bắt buộc phải là HTTP 201 kèm `id >= 1` và `invitee.login` khớp đúng người vừa mời; nếu lệch thì báo lỗi 502, nếu khớp thì trả về trạng thái `pending`.
     */
    public function run(string $owner, string $repo, string $username): array
    {
        $login = CollaboratorInput::login($username);
        $scope = $this->repository->open($owner, $repo, true);
        CollaboratorInput::target($scope, $login);
        // Kiểm tra trùng thành viên (so sánh không phân biệt chữ hoa/thường) để tránh ghi đè quyền đang có của họ.
        foreach ($this->repository->members($scope) as $member) if (is_string($member['login'] ?? null) && strcasecmp($member['login'], $login) === 0) throw new GitHubException('Tài khoản này đã có trong danh sách Collaborators. Không thay đổi quyền hiện tại.', 409);
        // Kiểm tra xem tài khoản này đã có lời mời đang chờ chấp nhận hay chưa.
        foreach ($this->repository->invitations($scope) as $invitation) if (is_string($invitation['invitee']['login'] ?? null) && strcasecmp($invitation['invitee']['login'], $login) === 0) throw new GitHubException('Tài khoản này đang có lời mời chờ chấp nhận.', 409);
        // Gửi yêu cầu thêm cộng tác viên với quyền mặc định 'push' (Write) lên GitHub API.
        $result = $this->repository->access->write($scope, 'collaborators/' . rawurlencode($login), 'PUT', ['permission' => 'push']);
        // HTTP 204 nghĩa là tài khoản đã được kích hoạt làm cộng tác viên ngay (không cần bước chờ xác nhận lời mời).
        if ($result['status'] === 204) return ['login' => $login, 'state' => 'active'];
        $data = $result['data'];
        // Khi tạo lời mời mới, GitHub phải trả HTTP 201 kèm ID hợp lệ và đúng username người được mời.
        if ($result['status'] !== 201 || !is_int($data['id'] ?? null) || $data['id'] < 1 || !is_string($data['invitee']['login'] ?? null) || strcasecmp($data['invitee']['login'], $login) !== 0) {
            throw new GitHubException('GitHub đã nhận yêu cầu nhưng phản hồi lời mời không hợp lệ. Hãy tải lại danh sách trước khi thử lại.', 502);
        }
        return ['login' => $data['invitee']['login'], 'state' => 'pending'];
    }
}
