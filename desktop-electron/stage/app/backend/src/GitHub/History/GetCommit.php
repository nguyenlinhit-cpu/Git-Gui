<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này dùng để lấy thông tin chi tiết của MỘT commit cụ thể trên GitHub:
 *   nội dung commit, danh sách commit cha (parents), thống kê số dòng thêm/xóa
 *   và danh sách các tệp đã thay đổi kèm nội dung diff (`patch`).
 * - Giống như việc mở một "hồ sơ chi tiết" của lần lưu code đó để xem chính xác
 *   ai đã sửa tệp nào và sửa những dòng nào.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / router API chi tiết commit khi người dùng nhấp chọn
 *   một commit trong màn hình lịch sử GitHub.
 * - Gọi tới:
 *   + `CommitData::sha()` và `CommitData::normalize()` để kiểm tra và chuẩn hóa commit.
 *   + `App\GitHub\Repository\RepositoryAccess` (`open()`, `get()`) để gọi endpoint
 *     `commits/{sha}?per_page=100&page={page}` trên GitHub.
 *   + `App\GitHub\GitHubException` khi tham số hoặc dữ liệu GitHub không hợp lệ.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra mã `$sha` hợp lệ và số trang tệp `$page` nằm trong giới hạn 1..30
 *    (vì GitHub chỉ trả tối đa 3.000 tệp cho một commit).
 * 2. Gọi API GitHub lấy chi tiết commit tại trang yêu cầu.
 * 3. Chuẩn hóa thông tin commit, danh sách tệp thay đổi (`files`), danh sách commit
 *    cha (`parents`) và thống kê dòng (`stats`).
 * 4. Trả kèm cờ `hasNext` (còn trang sau hay không) và `limited` (đã chạm trần 30 trang).
 * ============================================================================
 */
namespace App\GitHub\History;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class GetCommit
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `GetCommit` với dịch vụ kết nối kho GitHub.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$access` (tùy chọn, mặc định tạo mới `RepositoryAccess`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Repository\RepositoryAccess` vào thuộc tính `$this->access`.
     *
     * Cách hoạt động:
     * - Bước 1: Gán đối tượng truy cập API GitHub vào thuộc tính chỉ đọc để hàm `run()` sử dụng.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Chức năng:
     * - Tải chi tiết một commit (thông tin tác giả, commit cha, thống kê thêm/xóa và
     *   danh sách tệp thay đổi theo từng trang 100 tệp).
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     *   + `$sha`: mã commit đầy đủ (40 hoặc 64 ký tự hexa).
     *   + `$page`: số trang danh sách tệp muốn lấy (mặc định `1`, tối đa `30`).
     * - Đầu ra: Mảng chứa `commit`, `parents`, `stats`, `files`, `hasNext`, `limited`.
     *   Ném `GitHubException` (400 nếu đầu vào sai, 502 nếu dữ liệu GitHub sai định dạng).
     *
     * Gọi đến đâu:
     * - Gọi `CommitData::sha($sha)` và `CommitData::normalize($data)`.
     * - Gọi `$this->access->open($owner, $repo)` và `$this->access->get($scope, 'commits/...')`.
     * - Ném `App\GitHub\GitHubException` khi có lỗi xác thực dữ liệu.
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$sha` và đảm bảo `$page` nằm trong khoảng 1 đến 30.
     * - Bước 2: Mở `$scope` và gọi API GitHub lấy commit kèm tối đa 100 tệp của trang `$page`.
     * - Bước 3: Chuẩn hóa thông tin commit và kiểm tra mã SHA trả về khớp với `$sha` yêu cầu,
     *   đồng thời `files` phải là một danh sách hợp lệ.
     * - Bước 4: Biến đổi từng tệp thành cấu trúc thống nhất (`path`, `oldPath`, `newPath`,
     *   `status`, `additions`, `deletions`, `patch`), trong đó tệp bị xóa sẽ có `newPath = null`.
     * - Bước 5: Nếu GitHub có trả về `parents` và `stats`, kiểm tra chặt kiểu dữ liệu rồi
     *   trích xuất; cuối cùng tính `hasNext` và `limited` để giao diện biết có tải thêm được không.
     */
    public function run(string $owner, string $repo, string $sha, int $page = 1): array
    {
        CommitData::sha($sha);
        // GitHub giới hạn tối đa 3.000 tệp mỗi commit (30 trang x 100 tệp/trang)
        if ($page < 1 || $page > 30) throw new GitHubException('Trang tệp commit không hợp lệ.', 400);
        $scope = $this->access->open($owner, $repo);
        $data = $this->access->get($scope, 'commits/' . $sha . '?per_page=100&page=' . $page);
        $commit = CommitData::normalize($data);
        // Đối chiếu SHA trả về khớp đúng với SHA yêu cầu (không phân biệt hoa/thường) và phải có danh sách files
        if (strcasecmp($commit['sha'], $sha) !== 0 || !is_array($data['files'] ?? null) || !array_is_list($data['files'])) throw new GitHubException('GitHub trả về chi tiết commit không hợp lệ.', 502);
        $files = [];
        foreach ($data['files'] as $file) {
            if (!is_string($file['filename'] ?? null) || !is_string($file['status'] ?? null)) throw new GitHubException('GitHub trả về tệp commit thiếu đường dẫn hoặc trạng thái.', 502);
            // Chuẩn hóa đường dẫn cũ/mới: tệp đổi tên lấy previous_filename làm oldPath, tệp bị xóa có newPath = null
            $files[] = ['path' => $file['filename'], 'oldPath' => is_string($file['previous_filename'] ?? null) ? $file['previous_filename'] : $file['filename'],
                'newPath' => $file['status'] === 'removed' ? null : $file['filename'], 'status' => $file['status'],
                'additions' => (int) ($file['additions'] ?? 0), 'deletions' => (int) ($file['deletions'] ?? 0),
                'patch' => is_string($file['patch'] ?? null) ? $file['patch'] : null];
        }
        $parents = null;
        // Nếu GitHub gửi kèm danh sách commit cha, xác thực từng SHA cha phải đúng chuẩn 40/64 ký tự hexa
        if (array_key_exists('parents', $data)) {
            if (!is_array($data['parents']) || !array_is_list($data['parents'])) throw new GitHubException('GitHub trả về danh sách parent không hợp lệ.', 502);
            $parents = [];
            foreach ($data['parents'] as $parent) {
                if (!is_string($parent['sha'] ?? null) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $parent['sha'])) throw new GitHubException('GitHub trả về parent thiếu SHA hợp lệ.', 502);
                $parents[] = $parent['sha'];
            }
        }
        $stats = null;
        // Nếu có mục thống kê dòng code, đảm bảo additions/deletions/total đều là số nguyên không âm
        if (array_key_exists('stats', $data)) {
            foreach (['additions', 'deletions', 'total'] as $field) if (!is_int($data['stats'][$field] ?? null) || $data['stats'][$field] < 0) throw new GitHubException('GitHub trả về thống kê commit không hợp lệ.', 502);
            $stats = array_intersect_key($data['stats'], array_flip(['additions', 'deletions', 'total']));
        }
        // hasNext = true khi trang hiện tại đủ 100 tệp và chưa tới trang 30; limited = true khi chạm trần 30 trang
        return ['commit' => $commit, 'parents' => $parents, 'stats' => $stats, 'files' => $files, 'hasNext' => count($files) === 100 && $page < 30, 'limited' => count($files) === 100 && $page === 30];
    }
}
