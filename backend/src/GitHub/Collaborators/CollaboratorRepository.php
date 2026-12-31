<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này là lớp truy cập dữ liệu trung tâm cho toàn bộ tính năng quản lý cộng tác viên (Collaborators) của repository trên GitHub.
 * - Vì GitHub chỉ cho phép quản trị viên (admin) xem và quản lý danh sách cộng tác viên/lời mời, lớp này tự động kiểm tra quyền `admin` ngay khi mở repository và cung cấp sẵn các hàm đọc toàn bộ thành viên trực tiếp và lời mời đang chờ (tự động xử lý phân trang và kiểm tra dữ liệu trả về).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi bởi `ListCollaborators`, `AddCollaborator`, `RemoveCollaborator`, và `CancelCollaboratorInvitation`.
 * - Gọi tới `App\GitHub\Repository\RepositoryAccess` (thông qua thuộc tính công khai `$access`) để mở repo, đọc phân trang (`all()`) và gửi yêu cầu ghi (`write()`).
 * - Sử dụng `App\GitHub\GitHubException` để báo lỗi thiếu quyền admin (403) hoặc dữ liệu trả về từ GitHub bị thiếu trường bắt buộc (502).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `open()` mở kết nối repo qua `RepositoryAccess::open()` rồi kiểm tra bắt buộc `permissions.admin === true`.
 * 2. `members()` lấy toàn bộ cộng tác viên trực tiếp (`collaborators?affiliation=direct`) qua mọi trang và xác minh mỗi phần tử đều có `login`.
 * 3. `invitations()` lấy toàn bộ lời mời đang chờ (`invitations`) qua mọi trang và xác minh mỗi lời mời có `id` dương hợp lệ cùng cấu trúc `invitee` đúng kiểu mảng (nếu có).
 */
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class CollaboratorRepository
{
    /**
     * Chức năng: Khởi tạo lớp quản lý truy cập dữ liệu cộng tác viên cho repository GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$access` - đối tượng `RepositoryAccess` dùng để gửi yêu cầu có xác thực tới GitHub API (mặc định tạo mới; được để `public readonly` để các lớp nghiệp vụ có thể gọi `$repository->access->write(...)`).
     * - Đầu ra: Không trả về giá trị; lưu `$access` làm thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Repository\RepositoryAccess`.
     * Cách hoạt động:
     * - Bước 1: Nhận và gắn đối tượng `$access` vào thuộc tính công khai chỉ đọc của lớp.
     */
    public function __construct(public readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Chức năng: Mở phiên làm việc với repository và bắt buộc xác minh người dùng hiện tại có quyền quản trị (admin).
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     *   + `$write`: Đặt `true` khi cần thay đổi (thêm/gỡ/hủy lời mời), `false` khi chỉ xem danh sách.
     * - Đầu ra: Mảng `$scope` chứa ngữ cảnh làm việc với repository; ném `GitHubException` (403) nếu người dùng không có quyền admin.
     * Gọi đến đâu: Gọi `RepositoryAccess::open()` và ném `GitHubException`.
     * Cách hoạt động:
     * - Bước 1: Gọi `$this->access->open($owner, $repo, $write)` để xác thực token, tải metadata repo và kiểm tra quyền ghi (nếu `$write = true`).
     * - Bước 2: Kiểm tra nghiêm ngặt `permissions.admin === true` trong metadata; nếu không phải admin thì dừng và báo lỗi 403.
     * - Bước 3: Trả về `$scope` để các bước tiếp theo sử dụng.
     */
    public function open(string $owner, string $repo, bool $write = false): array
    {
        $scope = $this->access->open($owner, $repo, $write);
        // Quản lý Collaborators trên GitHub bắt buộc phải có quyền admin trên repository.
        if (($scope['metadata']['permissions']['admin'] ?? false) !== true) throw new GitHubException('Cần quyền admin của repository để quản lý Collaborators.', 403);
        return $scope;
    }

    /**
     * Chức năng: Tải toàn bộ danh sách cộng tác viên trực tiếp (direct collaborators) của repository qua mọi trang kết quả.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$scope` - ngữ cảnh repository đã mở từ `open()`.
     * - Đầu ra: Mảng danh sách các cộng tác viên thô từ GitHub; ném `GitHubException` (502) nếu bất kỳ phần tử nào thiếu `login`.
     * Gọi đến đâu: Gọi `RepositoryAccess::all()` đến endpoint `GET repos/{owner}/{repo}/collaborators?affiliation=direct`, và ném `GitHubException`.
     * Cách hoạt động:
     * - Bước 1: Gọi `$this->access->all()` với tham số `affiliation=direct` để chỉ lấy cộng tác viên trực tiếp của repo (tránh lẫn thành viên gián tiếp từ tổ chức ngoài phạm vi quản lý trực tiếp).
     * - Bước 2: Duyệt qua từng phần tử để đảm bảo mỗi mục đều là mảng có chứa chuỗi `login` không rỗng.
     * - Bước 3: Trả về danh sách thành viên đã kiểm tra hợp lệ.
     */
    public function members(array $scope): array
    {
        // Chỉ lấy cộng tác viên gắn trực tiếp vào repo (affiliation=direct) và tự động gom hết tất cả các trang.
        $items = $this->access->all($scope, 'collaborators?affiliation=direct');
        // Xác minh từng mục trả về từ GitHub đều có username (login) hợp lệ.
        foreach ($items as $item) if (!is_array($item) || !is_string($item['login'] ?? null) || $item['login'] === '') throw new GitHubException('GitHub trả về cộng tác viên thiếu username.', 502);
        return $items;
    }

    /**
     * Chức năng: Tải toàn bộ danh sách lời mời cộng tác viên đang chờ chấp nhận của repository qua mọi trang kết quả.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$scope` - ngữ cảnh repository đã mở từ `open()`.
     * - Đầu ra: Mảng các lời mời đang chờ từ GitHub; ném `GitHubException` (502) nếu lời mời thiếu ID dương hợp lệ hoặc trường `invitee` sai kiểu.
     * Gọi đến đâu: Gọi `RepositoryAccess::all()` đến endpoint `GET repos/{owner}/{repo}/invitations`, và ném `GitHubException`.
     * Cách hoạt động:
     * - Bước 1: Gọi `$this->access->all($scope, 'invitations')` để lấy đủ mọi lời mời đang chờ qua các trang.
     * - Bước 2: Kiểm tra từng lời mời phải có `id` là số nguyên `>= 1`.
     * - Bước 3: Nếu trường `invitee` có mặt, đảm bảo nó phải là một mảng thông tin người nhận hợp lệ.
     * - Bước 4: Trả về toàn bộ danh sách lời mời đã xác minh.
     */
    public function invitations(array $scope): array
    {
        $items = $this->access->all($scope, 'invitations');
        foreach ($items as $item) {
            // Đảm bảo mỗi lời mời có mã định danh số nguyên dương hợp lệ (cần dùng nếu sau này hủy lời mời).
            if (!is_array($item) || !is_int($item['id'] ?? null) || $item['id'] < 1) throw new GitHubException('GitHub trả về lời mời thiếu ID hợp lệ.', 502);
            // Nếu có thông tin người được mời (invitee), nó bắt buộc phải là mảng (có thể null/vắng nếu tài khoản bị xóa).
            if (isset($item['invitee']) && !is_array($item['invitee'])) throw new GitHubException('GitHub trả về người nhận lời mời không hợp lệ.', 502);
        }
        return $items;
    }
}
