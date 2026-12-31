<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ TẠO MỘT NHÁNH (BRANCH) MỚI ngay trên repository GitHub từ một nhánh nguồn có sẵn.
 * - Có thể hình dung giống như việc bạn nhân bản một "đường ray phát triển" mới xuất phát từ điểm mới nhất của nhánh nguồn (ví dụ: tạo nhánh `feature/login` từ nhánh `main`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng bấm nút tạo nhánh mới trên giao diện quản lý nhánh GitHub.
 * - Gọi tới `BranchRepository` để kiểm tra tên nhánh, mở quyền ghi repository, lấy mã commit mới nhất của nhánh nguồn và gọi GitHub API tạo ref mới (`POST repos/{owner}/{repo}/git/refs`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tên nhánh mới có đúng quy tắc Git không.
 * 2. Xác thực phiên đăng nhập và đảm bảo người dùng có quyền ghi vào repository.
 * 3. Tra cứu nhánh nguồn trên GitHub để lấy mã commit mới nhất (`commit.sha`).
 * 4. Gửi lệnh tạo tham chiếu nhánh mới (`refs/heads/{name}`) trỏ đúng vào mã commit đó, rồi trả về tên nhánh vừa tạo.
 */
namespace App\GitHub\Branches;

final class CreateBranch
{
    /**
     * Chức năng: Khởi tạo dịch vụ tạo nhánh mới trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `BranchRepository` dùng để giao tiếp với GitHub API (mặc định tự khởi tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` để sử dụng trong hàm `run()`.
     * Gọi đến đâu: Sử dụng `App\GitHub\Branches\BranchRepository`.
     * Cách hoạt động:
     * - Bước 1: Nhận và gắn đối tượng `$repository` (cho phép truyền bản giả lập khi chạy kiểm thử tự động).
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Chức năng: Thực hiện tạo nhánh mới tên `$name` xuất phát từ commit mới nhất của nhánh `$source`.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository (tài khoản hoặc tổ chức).
     *   + `$repo`: Tên repository.
     *   + `$name`: Tên nhánh mới muốn tạo.
     *   + `$source`: Tên nhánh nguồn làm điểm xuất phát.
     * - Đầu ra: Mảng `['name' => $name]` xác nhận tên nhánh vừa tạo thành công.
     * Gọi đến đâu:
     * - `BranchRepository::validateName()` để kiểm tra tên nhánh mới.
     * - `BranchRepository::open()` (với `$write = true`) để xác nhận quyền ghi repository.
     * - `BranchRepository::branch()` để lấy thông tin và mã SHA của nhánh nguồn.
     * - `BranchRepository::write()` gửi `POST repos/{owner}/{repo}/git/refs`.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên nhánh mới `$name` hợp lệ theo luật Git.
     * - Bước 2: Mở kết nối repository ở chế độ ghi (`write = true`); nếu người dùng không có quyền ghi hoặc repo bị lưu trữ (archived), hệ thống sẽ dừng và báo lỗi 403.
     * - Bước 3: Tải thông tin nhánh nguồn `$source` (đồng thời kiểm tra tên `$source` hợp lệ và tồn tại trên GitHub) để lấy mã commit mới nhất (`$branch['commit']['sha']`).
     * - Bước 4: Gửi yêu cầu `POST` tới `git/refs` với `ref = refs/heads/{name}` và `sha` của nhánh nguồn để GitHub tạo nhánh mới.
     * - Bước 5: Trả về mảng chứa tên nhánh mới đã tạo.
     */
    public function run(string $owner, string $repo, string $name, string $source): array
    {
        BranchRepository::validateName($name);
        $scope = $this->repository->open($owner, $repo, true);
        // Lấy thông tin nhánh nguồn để biết chính xác mã commit SHA mà nhánh mới sẽ trỏ tới.
        $branch = $this->repository->branch($scope, $source);
        // Tạo Git reference mới dưới dạng refs/heads/<tên_nhánh> trên GitHub.
        $this->repository->write($scope, 'git/refs', 'POST', ['ref' => 'refs/heads/' . $name, 'sha' => $branch['commit']['sha']]);
        return ['name' => $name];
    }
}
