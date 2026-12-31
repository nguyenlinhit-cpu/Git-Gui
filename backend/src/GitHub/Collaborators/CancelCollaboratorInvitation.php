<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ HỦY MỘT LỜI MỜI CỘNG TÁC VIÊN ĐANG CHỜ (PENDING INVITATION) trên repository GitHub.
 * - Trước khi hủy, hệ thống luôn kiểm tra xem mã lời mời (`$id`) có thực sự thuộc danh sách lời mời đang còn hiệu lực của đúng repository này hay không, tránh xóa nhầm hoặc gặp lỗi khi lời mời đã bị người nhận chấp nhận/hết hạn trước đó.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi quản trị viên bấm nút hủy một lời mời trong danh sách Collaborators trên giao diện GitHub.
 * - Gọi tới `CollaboratorRepository::open()` để xác minh quyền admin + quyền ghi, `CollaboratorRepository::invitations()` để đối chiếu lời mời hiện có, và `RepositoryAccess::write()` gửi `DELETE repos/{owner}/{repo}/invitations/{id}`.
 * - Dùng `App\GitHub\GitHubException` khi ID không hợp lệ (400) hoặc lời mời không còn tồn tại trong repo (409).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra ID lời mời phải là số nguyên dương (`>= 1`).
 * 2. Mở repository với yêu cầu quyền admin và quyền ghi (`write = true`).
 * 3. Tải danh sách lời mời đang chờ của repository và tìm đúng lời mời có ID trùng khớp.
 * 4. Nếu tìm thấy, gửi lệnh `DELETE invitations/{id}` lên GitHub và trả về ID vừa hủy; nếu không tìm thấy, báo lỗi 409 nhắc người dùng tải lại danh sách.
 */
namespace App\GitHub\Collaborators;
use App\GitHub\GitHubException;

final class CancelCollaboratorInvitation
{
    /**
     * Chức năng: Khởi tạo dịch vụ hủy lời mời cộng tác viên.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `CollaboratorRepository` dùng để truy cập dữ liệu cộng tác viên và lời mời (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Collaborators\CollaboratorRepository`.
     * Cách hoạt động:
     * - Bước 1: Nhận và lưu đối tượng `$repository` để dùng trong hàm `run()`.
     */
    public function __construct(private readonly CollaboratorRepository $repository = new CollaboratorRepository()) {}

    /**
     * Chức năng: Xác minh lời mời theo `$id` vẫn đang còn hiệu lực trong repository rồi gửi lệnh hủy lời mời đó trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     *   + `$id`: Mã số nguyên dương của lời mời cần hủy (lấy từ danh sách lời mời của GitHub).
     * - Đầu ra: Mảng `['id' => $id]` xác nhận mã lời mời vừa hủy thành công.
     * Gọi đến đâu:
     * - `CollaboratorRepository::open()` (với `$write = true`) để kiểm tra quyền admin và trạng thái ghi.
     * - `CollaboratorRepository::invitations()` để lấy toàn bộ lời mời đang chờ trong repo.
     * - `RepositoryAccess::write()` gửi `DELETE repos/{owner}/{repo}/invitations/{id}`.
     * - Ném `GitHubException` (400 nếu `$id < 1`, 409 nếu lời mời không còn trong danh sách hiện tại).
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$id >= 1`; nếu không hợp lệ thì báo lỗi 400 ngay lập tức.
     * - Bước 2: Mở repository ở chế độ ghi với quyền admin bắt buộc.
     * - Bước 3: Duyệt danh sách lời mời đang chờ của repository để chắc chắn `$id` thực sự thuộc kho chứa này và chưa bị hủy/chấp nhận.
     * - Bước 4: Khi khớp ID, gửi lệnh `DELETE` tới `invitations/{id}` và trả về `['id' => $id]`.
     * - Bước 5: Nếu duyệt hết mà không thấy `$id`, ném lỗi 409 thông báo lời mời không còn hiệu lực để người dùng tải lại danh sách.
     */
    public function run(string $owner, string $repo, int $id): array
    {
        // Chặn ID không phải số nguyên dương trước khi gọi mạng.
        if ($id < 1) throw new GitHubException('ID lời mời không hợp lệ.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        // Đối chiếu trong danh sách lời mời thực tế của repo để tránh hủy nhầm ID không tồn tại hoặc đã hết hiệu lực.
        foreach ($this->repository->invitations($scope) as $invitation) if (($invitation['id'] ?? null) === $id) {
            $this->repository->access->write($scope, 'invitations/' . $id, 'DELETE');
            return ['id' => $id];
        }
        throw new GitHubException('Lời mời không còn hiệu lực trong repository này. Hãy tải lại danh sách.', 409);
    }
}
