<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ XÓA MỘT NHÁNH (BRANCH) trên repository GitHub một cách an toàn.
 * - Trước khi xóa, hệ thống luôn kiểm tra các rào chắn an toàn để tránh sự cố nghiêm trọng như xóa nhầm nhánh mặc định (ví dụ `main`) hoặc nhánh đang được bật chế độ bảo vệ (protected branch).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng chọn xóa một nhánh trên giao diện GitHub.
 * - Gọi tới `BranchRepository` để kiểm tra tên nhánh, xác thực quyền ghi, đọc trạng thái bảo vệ của nhánh và gửi lệnh xóa `DELETE repos/{owner}/{repo}/git/refs/heads/{name}`.
 * - Sử dụng `App\GitHub\GitHubException` để trả về thông báo lỗi rõ ràng khi vi phạm điều kiện an toàn.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tính hợp lệ của tên nhánh muốn xóa.
 * 2. Mở repository với yêu cầu quyền ghi (`write = true`).
 * 3. Chặn nếu nhánh đó là nhánh mặc định hoặc đang được bảo vệ (`protected = true`).
 * 4. Gửi lệnh `DELETE` lên GitHub API để gỡ bỏ nhánh và trả về tên nhánh đã xóa cùng tên nhánh mặc định hiện tại.
 */
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class DeleteBranch
{
    /**
     * Chức năng: Khởi tạo dịch vụ xóa nhánh trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `BranchRepository` để tương tác với GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` để dùng khi gọi `run()`.
     * Gọi đến đâu: Sử dụng `App\GitHub\Branches\BranchRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` vào thuộc tính chỉ đọc của lớp.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Chức năng: Kiểm tra an toàn và thực hiện xóa nhánh `$name` khỏi repository trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     *   + `$name`: Tên nhánh cần xóa.
     * - Đầu ra: Mảng `['name' => $name, 'defaultBranch' => ...]` gồm tên nhánh vừa xóa và tên nhánh mặc định hiện tại của repo.
     * Gọi đến đâu:
     * - `BranchRepository::validateName()` để kiểm tra định dạng tên nhánh.
     * - `BranchRepository::open()` để xác thực và kiểm tra quyền ghi.
     * - `BranchRepository::branch()` để kiểm tra nhánh có tồn tại và có đang được bảo vệ hay không.
     * - `BranchRepository::write()` gửi `DELETE repos/{owner}/{repo}/git/refs/heads/{name}`.
     * - Ném `GitHubException` (400 nếu xóa nhánh mặc định, 403 nếu xóa nhánh được bảo vệ).
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên nhánh `$name` có hợp lệ theo quy tắc Git không.
     * - Bước 2: Mở repository ở chế độ ghi (`write = true`) và lấy metadata kho chứa.
     * - Bước 3: So sánh `$name` với `default_branch`; nếu trùng, lập tức chặn và ném lỗi 400 (không cho xóa nhánh mặc định).
     * - Bước 4: Tải thông tin chi tiết nhánh để kiểm tra cờ `protected`; nếu nhánh đang được bảo vệ, chặn và ném lỗi 403.
     * - Bước 5: Mã hóa URL tên nhánh và gửi yêu cầu `DELETE` tới `git/refs/heads/{name}` để xóa nhánh trên GitHub.
     * - Bước 6: Trả về tên nhánh đã xóa và tên nhánh mặc định để giao diện cập nhật trạng thái (ví dụ chuyển về nhánh mặc định nếu đang xem nhánh vừa xóa).
     */
    public function run(string $owner, string $repo, string $name): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        // Rào chắn 1: Không bao giờ cho phép xóa nhánh mặc định của kho chứa.
        if ($name === ($scope['metadata']['default_branch'] ?? '')) throw new GitHubException('Không thể xóa nhánh mặc định.', 400);
        $branch = $this->repository->branch($scope, $name);
        // Rào chắn 2: Không cho phép xóa nhánh đang bật luật bảo vệ (Branch Protection).
        if (!empty($branch['protected'])) throw new GitHubException('Không thể xóa nhánh đang được bảo vệ.', 403);
        // Gửi lệnh xóa tham chiếu nhánh trên GitHub (rawurlencode giúp xử lý an toàn tên nhánh có dấu '/').
        $this->repository->write($scope, 'git/refs/heads/' . rawurlencode($name), 'DELETE');
        return ['name' => $name, 'defaultBranch' => $scope['metadata']['default_branch'] ?? ''];
    }
}
