<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ ĐỔI TÊN MỘT NHÁNH (RENAME BRANCH) đang có trên repository GitHub.
 * - Hệ thống kiểm tra phân quyền bổ sung: nếu đổi tên nhánh bình thường thì chỉ cần quyền ghi, nhưng nếu đổi tên nhánh mặc định hoặc nhánh đang được bảo vệ thì bắt buộc người dùng phải có quyền quản trị (admin).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng thực hiện đổi tên nhánh trên giao diện GitHub.
 * - Gọi tới `BranchRepository` để kiểm tra tên cũ/tên mới, mở repository ở chế độ ghi, đọc thông tin nhánh cũ và gửi yêu cầu `POST repos/{owner}/{repo}/branches/{name}/rename`.
 * - Sử dụng `App\GitHub\GitHubException` khi tên mới trùng tên cũ hoặc người dùng thiếu quyền quản trị.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tính hợp lệ của cả tên nhánh cũ và tên nhánh mới, đồng thời đảm bảo hai tên phải khác nhau.
 * 2. Mở repository với quyền ghi (`write = true`) và tải thông tin chi tiết của nhánh cũ.
 * 3. Nếu nhánh cũ là nhánh mặc định hoặc nhánh được bảo vệ, kiểm tra người dùng có quyền `admin` hay không; nếu không thì chặn với lỗi 403.
 * 4. Gửi yêu cầu đổi tên lên GitHub API và trả về cặp tên cũ – tên mới.
 */
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class RenameBranch
{
    /**
     * Chức năng: Khởi tạo dịch vụ đổi tên nhánh trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `BranchRepository` để giao tiếp GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` để dùng trong `run()`.
     * Gọi đến đâu: Sử dụng `App\GitHub\Branches\BranchRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` vào thuộc tính chỉ đọc của lớp.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Chức năng: Đổi tên nhánh `$name` sang tên mới `$newName` trên repository GitHub sau khi kiểm tra hợp lệ và phân quyền.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     *   + `$name`: Tên nhánh hiện tại cần đổi.
     *   + `$newName`: Tên nhánh mới muốn đặt.
     * - Đầu ra: Mảng `['oldName' => $name, 'name' => $newName]` xác nhận tên trước và sau khi đổi.
     * Gọi đến đâu:
     * - `BranchRepository::validateName()` cho cả `$name` và `$newName`.
     * - `BranchRepository::open()` với `$write = true`.
     * - `BranchRepository::branch()` để kiểm tra nhánh cũ tồn tại và xem cờ `protected`.
     * - `BranchRepository::write()` gửi `POST repos/{owner}/{repo}/branches/{name}/rename`.
     * - Ném `GitHubException` (400 nếu tên mới trùng tên cũ, 403 nếu thiếu quyền admin với nhánh mặc định/bảo vệ).
     * Cách hoạt động:
     * - Bước 1: Xác thực tên nhánh cũ và tên nhánh mới theo quy tắc Git.
     * - Bước 2: Chặn ngay với lỗi 400 nếu tên mới hoàn toàn giống tên hiện tại.
     * - Bước 3: Mở repository với quyền ghi (`write = true`) và lấy dữ liệu chi tiết nhánh `$name`.
     * - Bước 4: Kiểm tra bảo mật: nếu `$name` là nhánh mặc định hoặc có `protected = true`, người dùng bắt buộc phải có quyền `permissions.admin`; nếu thiếu sẽ báo lỗi 403.
     * - Bước 5: Mã hóa URL tên nhánh cũ và gửi yêu cầu `POST` tới `branches/{name}/rename` với `['new_name' => $newName]`.
     * - Bước 6: Trả về mảng chứa tên cũ (`oldName`) và tên mới (`name`).
     */
    public function run(string $owner, string $repo, string $name, string $newName): array
    {
        BranchRepository::validateName($name);
        BranchRepository::validateName($newName);
        // Không gửi yêu cầu vô ích nếu người dùng nhập lại đúng tên nhánh đang có.
        if ($name === $newName) throw new GitHubException('Tên mới phải khác tên nhánh hiện tại.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        $branch = $this->repository->branch($scope, $name);
        // Nếu đổi tên nhánh mặc định hoặc nhánh đang được bảo vệ thì bắt buộc tài khoản phải có quyền quản trị (admin).
        if (($name === ($scope['metadata']['default_branch'] ?? '') || !empty($branch['protected'])) && empty($scope['metadata']['permissions']['admin'])) {
            throw new GitHubException('Cần quyền quản trị để đổi tên nhánh mặc định hoặc nhánh được bảo vệ.', 403);
        }
        $this->repository->write($scope, 'branches/' . rawurlencode($name) . '/rename', 'POST', ['new_name' => $newName]);
        return ['oldName' => $name, 'name' => $newName];
    }
}
