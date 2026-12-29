<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ GỘP HAI NHÁNH (MERGE BRANCHES) trực tiếp trên repository GitHub: đưa các thay đổi từ nhánh nguồn (`$source`) vào nhánh đích (`$target`).
 * - Giống như việc gộp bản nháp đã hoàn thiện (`feature/...`) vào bản chính (`main`) ngay trên máy chủ GitHub mà không cần kéo mã nguồn về máy tính cá nhân.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng bấm xác nhận gộp nhánh trên giao diện GitHub.
 * - Gọi tới `BranchRepository` để kiểm tra tên cả hai nhánh, mở quyền ghi repository, xác nhận hai nhánh đều tồn tại, và gửi yêu cầu `POST repos/{owner}/{repo}/merges`.
 * - Dùng `App\GitHub\GitHubException` khi người dùng chọn nhầm hai nhánh trùng tên nhau.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tên nhánh nguồn và nhánh đích đều hợp lệ và phải khác nhau.
 * 2. Mở kết nối repository với yêu cầu quyền ghi (`write = true`).
 * 3. Kiểm tra tồn tại cả nhánh nguồn (lấy mã commit SHA đầu nhánh) và nhánh đích.
 * 4. Gửi lệnh gộp nhánh lên GitHub API (`POST merges`) với `base = $target` và `head = SHA của $source`.
 * 5. Trả về kết quả gộp, trong đó `merged` là `false` nếu GitHub báo HTTP 204 (nghĩa là nhánh đích đã chứa sẵn mọi commit của nhánh nguồn, không có gì mới để gộp).
 */
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class MergeBranches
{
    /**
     * Chức năng: Khởi tạo dịch vụ gộp nhánh trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `BranchRepository` dùng để giao tiếp với GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` để dùng trong `run()`.
     * Gọi đến đâu: Sử dụng `App\GitHub\Branches\BranchRepository`.
     * Cách hoạt động:
     * - Bước 1: Nhận và lưu đối tượng `$repository` vào thuộc tính chỉ đọc.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Chức năng: Gộp nhánh nguồn `$source` vào nhánh đích `$target` trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository.
     *   + `$repo`: Tên repository.
     *   + `$source`: Tên nhánh nguồn chứa các thay đổi cần gộp vào.
     *   + `$target`: Tên nhánh đích sẽ nhận các thay đổi sau khi gộp.
     * - Đầu ra: Mảng `['source' => $source, 'target' => $target, 'merged' => bool]`, trong đó `merged = true` nếu có tạo commit gộp mới, `false` nếu nhánh đích đã cập nhật sẵn (HTTP 204).
     * Gọi đến đâu:
     * - `BranchRepository::validateName()` cho cả `$source` và `$target`.
     * - `BranchRepository::open()` với `$write = true`.
     * - `BranchRepository::branch()` để xác minh cả 2 nhánh tồn tại và lấy SHA mới nhất của `$source`.
     * - `BranchRepository::write()` gửi `POST repos/{owner}/{repo}/merges`.
     * - Ném `GitHubException` (400) nếu hai nhánh trùng tên.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tên nhánh nguồn và nhánh đích có hợp lệ theo luật Git không.
     * - Bước 2: Chặn và báo lỗi 400 nếu người dùng chọn cùng một nhánh làm cả nguồn lẫn đích.
     * - Bước 3: Mở repository ở chế độ ghi (`write = true`) để xác nhận quyền thao tác.
     * - Bước 4: Tải thông tin nhánh nguồn `$source` (lấy mã commit `sha` chính xác tại thời điểm bấm gộp) và xác minh nhánh đích `$target` đang tồn tại.
     * - Bước 5: Gọi API `POST merges` truyền `base` là tên nhánh đích và `head` là mã SHA vừa đọc (tránh trường hợp nhánh nguồn bị thay đổi bất ngờ ngay lúc gộp).
     * - Bước 6: Kiểm tra mã HTTP trả về (`status !== 204`): nếu là 204 tức không có gì mới để gộp (`merged = false`), ngược lại là đã gộp thành công (`merged = true`).
     */
    public function run(string $owner, string $repo, string $source, string $target): array
    {
        BranchRepository::validateName($source);
        BranchRepository::validateName($target);
        // Không thể tự gộp một nhánh vào chính nó.
        if ($source === $target) throw new GitHubException('Chọn hai nhánh khác nhau để gộp.', 400);
        $scope = $this->repository->open($owner, $repo, true);
        // Lấy thông tin nhánh nguồn (để chốt đúng commit SHA) và xác nhận nhánh đích thực sự tồn tại.
        $head = $this->repository->branch($scope, $source);
        $this->repository->branch($scope, $target);
        // Gửi lệnh gộp lên GitHub bằng SHA của nhánh nguồn để đảm bảo gộp đúng phiên bản đã kiểm tra.
        $result = $this->repository->write($scope, 'merges', 'POST', ['base' => $target, 'head' => $head['commit']['sha']]);
        // HTTP 204 từ GitHub nghĩa là nhánh đích đã chứa sẵn mọi commit của nhánh nguồn (nothing to merge).
        return ['source' => $source, 'target' => $target, 'merged' => $result['status'] !== 204];
    }
}
