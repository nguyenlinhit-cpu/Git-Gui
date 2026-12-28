<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này dùng để lấy danh sách các bước kiểm tra tự động (CI/CD checks và
 *   commit status, ví dụ: GitHub Actions chạy test, lint, build...) của một commit
 *   cụ thể trên GitHub và tổng hợp thành một trạng thái chung (thành công, thất bại,
 *   đang chạy, không xác định hoặc không có).
 * - Hiểu nôm na giống như xem "bảng điểm kiểm định chất lượng" (dấu tích xanh,
 *   dấu X đỏ, vòng tròn vàng) gắn cạnh mỗi commit trên GitHub.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint xử lý API lấy checks của commit trên backend
 *   (ví dụ khi người dùng bấm xem chi tiết commit trên giao diện Git GUI).
 * - Gọi tới:
 *   + `CommitData::sha()` để kiểm tra tính hợp lệ của mã commit.
 *   + `App\GitHub\Repository\RepositoryAccess` (`open()`, `get()`) để gọi 2 API GitHub:
 *     `commits/{sha}/status` và `commits/{sha}/check-runs`.
 *   + `App\GitHub\GitHubException` khi gặp lỗi xác thực hoặc dữ liệu sai định dạng.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra mã SHA và mở ngữ cảnh truy cập kho lưu trữ (`$scope`).
 * 2. Lần lượt tải toàn bộ các trang từ 2 nguồn của GitHub: `status` (hệ thống cũ)
 *    và `check-runs` (hệ thống mới như GitHub Actions).
 * 3. Quy đổi trạng thái của từng bước về 3 mức thống nhất: `success`, `failure`, `pending`.
 * 4. Nếu 1 trong 2 nguồn lỗi (trừ lỗi 401 hết phiên đăng nhập), ghi vào mảng `warnings`
 *    thay vì làm hỏng toàn bộ kết quả.
 * 5. Tổng hợp ra trạng thái chung `state`, số bài đạt (`passed`) và tổng số (`total`).
 * ============================================================================
 */
namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetCommitChecks
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `GetCommitChecks` với công cụ truy cập kho GitHub.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$access` (tùy chọn, mặc định tự tạo `new RepositoryAccess()`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Sử dụng `App\GitHub\Repository\RepositoryAccess` để thực hiện các lệnh gọi API GitHub.
     *
     * Cách hoạt động:
     * - Bước 1: Nhận đối tượng `RepositoryAccess` (cho phép truyền bản giả lập khi chạy test)
     *   và lưu vào thuộc tính chỉ đọc `$this->access`.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Chức năng:
     * - Tải toàn bộ danh sách kiểm tra tự động (Commit Statuses + Check Runs) của một commit
     *   và tính ra trạng thái tổng hợp cùng số lượng kiểm tra đạt/tổng.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho trên GitHub (tài khoản hoặc tổ chức).
     *   + `$repo`: tên kho lưu trữ.
     *   + `$sha`: mã định danh commit (40 hoặc 64 ký tự hexa).
     * - Đầu ra: Mảng gồm `items` (danh sách `[name, state]`), `state` (`failure`/`unknown`/
     *   `pending`/`success`/`none`), `passed` (số check đạt), `total` (tổng số check),
     *   và `warnings` (danh sách cảnh báo nếu một nguồn không tải được).
     *
     * Gọi đến đâu:
     * - Gọi `CommitData::sha($sha)` để xác thực mã SHA.
     * - Gọi `$this->access->open($owner, $repo)` để xác thực quyền truy cập repo.
     * - Gọi `$this->access->get($scope, 'commits/{sha}/status?...')` và
     *   `$this->access->get($scope, 'commits/{sha}/check-runs?...')`.
     * - Ném `App\GitHub\GitHubException` nếu lỗi 401 hoặc dữ liệu trả về sai chuẩn.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$sha` hợp lệ và mở `$scope` của kho `$owner/$repo`.
     * - Bước 2: Duyệt lần lượt 2 nguồn API (`status` lấy trường `statuses`, `check-runs`
     *   lấy trường `check_runs`), phân trang từng đợt 100 mục cho đến khi hết trang.
     * - Bước 3: Với từng mục kiểm tra, chuẩn hóa trạng thái về 3 giá trị: `success`,
     *   `failure`, hoặc `pending` (riêng `check-runs` chỉ tính đạt nếu đã `completed` và
     *   kết luận là `success`/`neutral`/`skipped`).
     * - Bước 4: Nếu gặp lỗi khi gọi 1 nguồn: lỗi 401 (chưa đăng nhập/hết token) sẽ ném ra ngay;
     *   các lỗi khác được gom vào `$warnings` để nguồn còn lại vẫn hiển thị bình thường.
     * - Bước 5: Tính trạng thái tổng thể theo thứ tự ưu tiên: có lỗi (`failure`) -> có cảnh báo
     *   (`unknown`) -> có mục đang chạy (`pending`) -> có mục và đều đạt (`success`) -> trống (`none`).
     */
    public function run(string $owner, string $repo, string $sha): array
    {
        CommitData::sha($sha);
        $scope = $this->access->open($owner, $repo);
        $items = []; $warnings = [];
        // Duyệt cả 2 cơ chế kiểm tra của GitHub: Commit Status API (cũ) và Check Runs API (mới)
        foreach (['status' => 'statuses', 'check-runs' => 'check_runs'] as $endpoint => $field) {
            try {
                // Phân trang liên tục (mỗi trang tối đa 100 mục) đến khi nhận về ít hơn 100 mục
                for ($page = 1; ; $page++) {
                    $data = $this->access->get($scope, 'commits/' . $sha . '/' . $endpoint . '?per_page=100&page=' . $page . ($endpoint === 'check-runs' ? '&filter=latest' : ''));
                    if (!is_array($data[$field] ?? null) || !array_is_list($data[$field])) throw new GitHubException('GitHub trả về danh sách checks không hợp lệ.', 502);
                    foreach ($data[$field] as $check) {
                        $name = $check[$endpoint === 'status' ? 'context' : 'name'] ?? null;
                        if (!is_string($name) || !is_string($check[$endpoint === 'status' ? 'state' : 'status'] ?? null)) throw new GitHubException('GitHub trả về check thiếu tên hoặc trạng thái.', 502);
                        // Chuẩn hóa trạng thái riêng của từng loại API về 3 trạng thái chung: success / failure / pending
                        if ($endpoint === 'status') $state = match ($check['state']) {'success' => 'success', 'failure', 'error' => 'failure', default => 'pending'};
                        else $state = $check['status'] !== 'completed' || empty($check['conclusion']) ? 'pending'
                            : (in_array($check['conclusion'], ['success', 'neutral', 'skipped'], true) ? 'success' : 'failure');
                        $items[] = ['name' => $name, 'state' => $state];
                    }
                    // Nếu trang hiện tại có ít hơn 100 phần tử nghĩa là đã đến trang cuối cùng
                    if (count($data[$field]) < 100) break;
                }
            } catch (GitHubException $error) {
                // Lỗi 401 (hết phiên/token không hợp lệ) bắt buộc báo ngay cho người dùng đăng nhập lại
                if ($error->status === 401) throw $error;
                // Các lỗi khác (ví dụ thiếu quyền đọc check-runs) chỉ ghi cảnh báo để giữ kết quả nguồn kia
                $warnings[] = 'Không tải được ' . $endpoint . ': ' . $error->getMessage();
            }
        }
        $states = array_column($items, 'state');
        // Xác định trạng thái tổng hợp theo thứ tự ưu tiên: failure > unknown (có warning) > pending > success > none
        $state = in_array('failure', $states, true) ? 'failure' : ($warnings ? 'unknown' : (in_array('pending', $states, true) ? 'pending' : ($items ? 'success' : 'none')));
        return ['items' => $items, 'state' => $state, 'passed' => count(array_filter($states, static fn ($state) => $state === 'success')), 'total' => count($items), 'warnings' => $warnings];
    }
}
