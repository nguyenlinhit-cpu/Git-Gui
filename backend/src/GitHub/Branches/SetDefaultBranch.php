<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ ĐẶT MỘT NHÁNH LÀM NHÁNH MẶC ĐỊNH (DEFAULT BRANCH) cho repository trên GitHub (ví dụ: chuyển nhánh chính từ `master` sang `main` hoặc `develop`).
 * - Vì thay đổi nhánh mặc định ảnh hưởng đến toàn bộ người dùng clone repo và các Pull Request mới, thao tác này yêu cầu bắt buộc quyền quản trị (admin) của repository.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng chọn đặt một nhánh làm nhánh mặc định trên giao diện GitHub.
 * - Gọi tới `BranchRepository` để kiểm tra tên nhánh, mở quyền ghi repository, xác nhận nhánh đích đang tồn tại và gửi yêu cầu `PATCH repos/{owner}/{repo}`.
 * - Dùng `App\GitHub\GitHubException` để từ chối khi người dùng không có quyền admin.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tên nhánh được chọn có hợp lệ theo quy tắc Git không.
 * 2. Mở repository với yêu cầu quyền ghi (`write = true`) và kiểm tra người dùng có quyền `admin` hay không.
 * 3. Xác minh nhánh được chọn thực sự tồn tại trên GitHub.
 * 4. Nếu nhánh đó khác nhánh mặc định cũ, gửi lệnh `PATCH` cập nhật `default_branch` lên GitHub; nếu đã là nhánh mặc định rồi thì bỏ qua bước gọi ghi để tiết kiệm request.
 * 5. Trả về tên nhánh mới, tên nhánh mặc định trước đó và cờ `changed` cho biết có thực sự thay đổi hay không.
 */
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class SetDefaultBranch
{
    /**
     * Chức năng: Khởi tạo dịch vụ đổi nhánh mặc định của repository trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `BranchRepository` dùng để giao tiếp với GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` để dùng trong `run()`.
     * Gọi đến đâu: Sử dụng `App\GitHub\Branches\BranchRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` vào thuộc tính chỉ đọc của lớp.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Chức năng: Đặt nhánh `$name` làm nhánh mặc định của repository sau khi kiểm tra quyền quản trị và sự tồn tại của nhánh.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     *   + `$name`: Tên nhánh muốn đặt làm nhánh mặc định.
     * - Đầu ra: Mảng `['name' => $name, 'previousDefault' => $previous, 'changed' => bool]` cho biết nhánh mặc định mới, nhánh cũ và trạng thái có thay đổi hay không.
     * Gọi đến đâu:
     * - `BranchRepository::validateName()` để kiểm tra định dạng tên nhánh.
     * - `BranchRepository::open()` với `$write = true`.
     * - `BranchRepository::branch()` để xác minh nhánh `$name` đang tồn tại trên GitHub.
     * - `BranchRepository::write()` gửi `PATCH repos/{owner}/{repo}` với payload `['default_branch' => $name]`.
     * - Ném `GitHubException` (403) nếu người dùng không có quyền admin.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên nhánh `$name` hợp lệ theo luật Git.
     * - Bước 2: Mở repository ở chế độ ghi (`write = true`) để tải metadata và kiểm tra repo không bị lưu trữ (archived).
     * - Bước 3: Kiểm tra cờ `permissions.admin`; nếu người dùng không phải admin thì chặn ngay với lỗi 403.
     * - Bước 4: Gọi `branch($scope, $name)` để chắc chắn nhánh này có thật trên GitHub trước khi đặt làm mặc định.
     * - Bước 5: So sánh với nhánh mặc định cũ (`$previous`); chỉ gửi lệnh `PATCH` khi tên mới thực sự khác tên cũ (tránh thao tác thừa).
     * - Bước 6: Trả về tên nhánh mặc định, nhánh trước đó và cờ `changed`.
     */
    public function run(string $owner, string $repo, string $name): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        // Chỉ người có quyền quản trị (admin) của repository mới được phép thay đổi nhánh mặc định.
        if (empty($scope['metadata']['permissions']['admin'])) {
            throw new GitHubException('Cần quyền quản trị repository để đổi nhánh mặc định.', 403);
        }
        // Xác minh nhánh mục tiêu thực sự tồn tại trên GitHub trước khi chuyển đổi.
        $this->repository->branch($scope, $name);
        $previous = $scope['metadata']['default_branch'] ?? '';
        // Chỉ gửi lệnh PATCH cập nhật lên GitHub nếu nhánh được chọn khác với nhánh mặc định hiện tại (chuỗi rỗng '' tương ứng endpoint gốc của repo).
        if ($previous !== $name) $this->repository->write($scope, '', 'PATCH', ['default_branch' => $name]);
        return ['name' => $name, 'previousDefault' => $previous, 'changed' => $previous !== $name];
    }
}
