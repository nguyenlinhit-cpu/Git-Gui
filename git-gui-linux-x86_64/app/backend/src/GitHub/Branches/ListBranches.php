<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này tải TOÀN BỘ DANH SÁCH NHÁNH (BRANCHES) của một repository trên GitHub để hiển thị lên giao diện người dùng.
 * - Vì GitHub chỉ trả về tối đa 100 nhánh cho mỗi lần hỏi (phân trang), file này tự động lặp qua tất cả các trang cho đến khi lấy đủ mọi nhánh, đồng thời trả về thông tin quyền hạn (có được sửa/xóa hay quản trị không) để giao diện biết nút nào nên bật hoặc ẩn.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng mở tab hoặc màn hình quản lý nhánh của một repository trên GitHub.
 * - Gọi tới `BranchRepository` để mở kết nối đọc repository và gửi các yêu cầu phân trang `GET repos/{owner}/{repo}/branches?per_page=100&page={page}`.
 * - Sử dụng `App\GitHub\GitHubException` để báo lỗi 502 nếu cấu trúc dữ liệu GitHub trả về không đúng định dạng mong đợi.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở phiên đọc repository qua `BranchRepository::open()` để lấy token, metadata và quyền hạn của người dùng hiện tại.
 * 2. Lặp lần lượt từ trang 1, mỗi trang lấy tối đa 100 nhánh, kiểm tra hợp lệ từng phần tử rồi rút gọn về 3 trường cần thiết (`name`, `sha`, `protected`).
 * 3. Dừng vòng lặp khi trang hiện tại trả về ít hơn 100 nhánh (tức là đã tới trang cuối).
 * 4. Trả về danh sách nhánh kèm nhánh mặc định và cờ quyền `canWrite`, `canAdmin`.
 */
namespace App\GitHub\Branches;
use App\GitHub\GitHubException;

final class ListBranches
{
    /**
     * Chức năng: Khởi tạo dịch vụ lấy danh sách nhánh của repository trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `BranchRepository` dùng để gọi API GitHub (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính nội bộ.
     * Gọi đến đâu: Sử dụng `App\GitHub\Branches\BranchRepository`.
     * Cách hoạt động:
     * - Bước 1: Nhận và lưu lại đối tượng `$repository` chỉ đọc.
     */
    public function __construct(private readonly BranchRepository $repository = new BranchRepository()) {}

    /**
     * Chức năng: Lấy đầy đủ danh sách tất cả các nhánh của repository cùng thông tin nhánh mặc định và quyền thao tác của người dùng.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Tên tài khoản hoặc tổ chức sở hữu repository.
     *   + `$repo`: Tên repository trên GitHub.
     * - Đầu ra: Mảng gồm:
     *   + `branches`: Danh sách nhánh, mỗi phần tử chứa `name` (tên nhánh), `sha` (mã commit mới nhất), `protected` (có được bảo vệ không).
     *   + `defaultBranch`: Tên nhánh mặc định hiện tại của repository.
     *   + `canWrite`: `true` nếu người dùng có quyền ghi và repo chưa bị archived.
     *   + `canAdmin`: `true` nếu người dùng có quyền quản trị (admin) của repository.
     * Gọi đến đâu:
     * - `BranchRepository::open()` để mở repository ở chế độ đọc và lấy metadata/quyền.
     * - `BranchRepository::get()` gọi lặp `GET repos/{owner}/{repo}/branches?per_page=100&page={page}`.
     * - Ném `GitHubException` (502) nếu dữ liệu trả về từ GitHub bị hỏng cấu trúc.
     * Cách hoạt động:
     * - Bước 1: Mở kết nối đọc repository bằng `open($owner, $repo)`.
     * - Bước 2: Khởi tạo mảng rỗng `$branches` và chạy vòng lặp phân trang bắt đầu từ `$page = 1`.
     * - Bước 3: Ở mỗi trang, tải tối đa 100 nhánh và xác minh kết quả là một danh sách (list) hợp lệ.
     * - Bước 4: Duyệt từng nhánh trong trang, kiểm tra bắt buộc phải có `name` và `commit.sha` kiểu chuỗi, rồi đưa vào mảng kết quả gọn gàng.
     * - Bước 5: Khi số lượng phần tử nhận được nhỏ hơn 100, dừng vòng lặp vì đã hết trang.
     * - Bước 6: Trả về danh sách nhánh kèm tên nhánh mặc định và các cờ phân quyền (`canWrite`, `canAdmin`) cho frontend.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $branches = [];
        // Lặp qua từng trang kết quả (mỗi trang tối đa 100 nhánh) cho đến khi lấy hết toàn bộ nhánh của kho chứa.
        for ($page = 1; ; $page++) {
            $items = $this->repository->get($scope, 'branches?per_page=100&page=' . $page);
            // Đảm bảo dữ liệu trả về là một danh sách tuần tự (array list), tránh lỗi khi API trả về cấu trúc lạ.
            if (!array_is_list($items)) throw new GitHubException('Danh sách nhánh GitHub không hợp lệ.', 502);
            foreach ($items as $item) {
                // Kiểm tra từng nhánh phải có đủ tên nhánh và mã commit SHA trước khi đưa vào kết quả.
                if (!is_array($item) || !is_string($item['name'] ?? null) || !is_string($item['commit']['sha'] ?? null)) {
                    throw new GitHubException('Danh sách nhánh thiếu tên hoặc commit.', 502);
                }
                $branches[] = ['name' => $item['name'], 'sha' => $item['commit']['sha'], 'protected' => !empty($item['protected'])];
            }
            // Nếu trang hiện tại có ít hơn 100 mục nghĩa là đã đến trang cuối cùng, thoát vòng lặp.
            if (count($items) < 100) break;
        }
        return ['branches' => $branches, 'defaultBranch' => $scope['metadata']['default_branch'] ?? '',
            'canWrite' => $scope['canWrite'], 'canAdmin' => !empty($scope['metadata']['permissions']['admin'])];
    }
}
