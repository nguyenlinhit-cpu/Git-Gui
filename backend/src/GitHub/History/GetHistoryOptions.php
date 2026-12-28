<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này lấy danh sách các lựa chọn dùng cho bộ lọc trong màn hình xem lịch sử
 *   commit GitHub: danh sách tên nhánh (`branches`) và danh sách tài khoản người
 *   đóng góp (`authors`).
 * - Hiểu đơn giản: đây là nguồn dữ liệu đổ vào hai ô thả xuống "Chọn nhánh" và
 *   "Lọc theo tác giả" trên giao diện.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint lấy tùy chọn bộ lọc lịch sử commit trên backend.
 * - Gọi tới:
 *   + `App\GitHub\Repository\RepositoryAccess` (`open()`, `all()`) để gọi 2 endpoint
 *     GitHub là `branches` và `contributors`.
 *   + `App\GitHub\GitHubException` để xử lý lỗi trả về hoặc dữ liệu thiếu tên.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở quyền truy cập kho lưu trữ (`$scope`).
 * 2. Lần lượt tải toàn bộ danh sách nhánh (`branches`) và người đóng góp (`contributors`).
 * 3. Rút trích tên nhánh (`name`) và tên đăng nhập tác giả (`login`).
 * 4. Nếu một danh sách gặp lỗi (không phải lỗi 401), ghi cảnh báo vào `warnings` để
 *    danh sách còn lại vẫn dùng được bình thường.
 * ============================================================================
 */
namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetHistoryOptions
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `GetHistoryOptions` với dịch vụ truy cập API GitHub.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$access` (tùy chọn, mặc định tạo `new RepositoryAccess()`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Dùng `App\GitHub\Repository\RepositoryAccess` làm công cụ gửi yêu cầu GitHub.
     *
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$access` vào thuộc tính chỉ đọc `$this->access`.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Chức năng:
     * - Tải danh sách nhánh và danh sách tác giả đóng góp của một kho GitHub để phục vụ
     *   cho bộ lọc lịch sử commit.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     * - Đầu ra: Mảng gồm 3 khóa: `branches` (mảng tên nhánh), `authors` (mảng tên đăng nhập
     *   người đóng góp), và `warnings` (mảng thông báo cảnh báo nếu một phần tải lỗi).
     *
     * Gọi đến đâu:
     * - Gọi `$this->access->open($owner, $repo)` để xác thực kho.
     * - Gọi `$this->access->all($scope, 'branches')` và `$this->access->all($scope, 'contributors')`.
     * - Ném `App\GitHub\GitHubException` nếu gặp lỗi 401 hoặc dữ liệu trả về thiếu tên.
     *
     * Cách hoạt động:
     * - Bước 1: Mở `$scope` của kho và khởi tạo mảng kết quả rỗng.
     * - Bước 2: Duyệt lần lượt 2 cặp mục tiêu: `branches` -> API `branches`, `authors` -> API `contributors`.
     * - Bước 3: Với mỗi phần tử nhận được, lấy trường `name` (cho nhánh) hoặc `login` (cho tác giả);
     *   nếu trống hoặc không phải chuỗi thì ném lỗi 502.
     * - Bước 4: Nếu một API lỗi: lỗi 401 sẽ ném ra ngay để yêu cầu đăng nhập lại; các lỗi khác
     *   được ghi vào `$result['warnings']` để không chặn mất phần dữ liệu còn lại.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->access->open($owner, $repo);
        $result = ['branches' => [], 'authors' => [], 'warnings' => []];
        // Tải tuần tự 2 danh sách: nhánh (branches) và người đóng góp (contributors)
        foreach (['branches' => 'branches', 'authors' => 'contributors'] as $key => $endpoint) {
            try {
                $items = $this->access->all($scope, $endpoint);
                foreach ($items as $item) {
                    // API branches trả về khóa 'name', còn API contributors trả về khóa 'login'
                    $name = $item[$key === 'branches' ? 'name' : 'login'] ?? null;
                    if (!is_string($name) || $name === '') throw new GitHubException('GitHub trả về lựa chọn lịch sử thiếu tên.', 502);
                    $result[$key][] = $name;
                }
            } catch (GitHubException $error) {
                // Lỗi 401 (hết phiên xác thực) không thể bỏ qua nên ném ra ngay
                if ($error->status === 401) throw $error;
                // Lỗi khác chỉ ghi cảnh báo để giao diện vẫn hiển thị danh sách còn lại
                $result['warnings'][] = 'Không tải được ' . $key . ': ' . $error->getMessage();
            }
        }
        return $result;
    }
}
