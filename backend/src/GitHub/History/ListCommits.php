<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này lấy danh sách các commit (lịch sử thay đổi) của một kho trên GitHub
 *   theo trang, hỗ trợ lọc theo nhánh/SHA (`ref`), theo đường dẫn tệp/thư mục
 *   (`path`), theo tác giả (`author`) và theo khoảng thời gian (`since`, `until`).
 * - Đặc biệt, khi tải trang 1 của một tên nhánh, file sẽ "neo" (chốt) lại mã SHA
 *   mới nhất tại thời điểm đó để khi người dùng bấm sang trang 2, trang 3 thì danh
 *   sách không bị lệch hoặc trùng lặp nếu có ai vừa đẩy commit mới lên nhánh.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API danh sách lịch sử commit GitHub.
 * - Gọi tới:
 *   + `App\GitHub\Branches\BranchRepository::validateName()` để kiểm tra tên nhánh/ref.
 *   + `App\GitHub\Repository\RepositoryAccess` (`open()`, `get()`) để gọi API
 *     `commits/{ref}` và `commits?...` trên GitHub.
 *   + `CommitData::normalize()` để chuẩn hóa từng commit trả về.
 *   + `App\GitHub\GitHubException` khi đầu vào sai hoặc API trả lỗi.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra an toàn mọi tham số đầu vào: tên nhánh/ref, số trang, đường dẫn tệp
 *    (chống ký tự điều khiển và vượt thư mục `..`), tên tác giả, mốc ngày UTC.
 * 2. Mở `$scope` của kho lưu trữ.
 * 3. Nếu đang ở trang 1 và `$ref` là tên nhánh (chưa phải SHA), gọi API lấy commit
 *    đỉnh của nhánh để chốt lại mã SHA làm điểm neo cho việc phân trang ổn định.
 * 4. Gọi API lấy 30 commit của trang yêu cầu; riêng trường hợp kho rỗng chưa có
 *    commit nào thì trả về danh sách rỗng thay vì báo lỗi.
 * 5. Chuẩn hóa danh sách commit và trả kèm cờ `hasNext` cùng mã `ref` đã neo.
 * ============================================================================
 */
namespace App\GitHub\History;

use App\GitHub\Branches\BranchRepository;
use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryAccess;

final class ListCommits
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `ListCommits` với công cụ gọi API kho GitHub.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$access` (tùy chọn, mặc định tạo mới `RepositoryAccess`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Repository\RepositoryAccess` vào `$this->access`.
     *
     * Cách hoạt động:
     * - Bước 1: Gán dịch vụ truy cập kho lưu trữ vào thuộc tính chỉ đọc để hàm `run()` sử dụng.
     */
    public function __construct(private readonly RepositoryAccess $access = new RepositoryAccess()) {}

    /**
     * Chức năng:
     * - Lấy một trang lịch sử commit (tối đa 30 commit/trang) từ GitHub theo nhánh/SHA
     *   và các bộ lọc tùy chọn (đường dẫn, tác giả, từ ngày, đến ngày).
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     *   + `$ref`: tên nhánh, tag hoặc mã SHA commit làm điểm bắt đầu.
     *   + `$path`: đường dẫn tệp/thư mục cần lọc lịch sử (mặc định rỗng = cả kho).
     *   + `$page`: số trang cần tải (mặc định `1`, tối đa `10000`).
     *   + `$filters`: mảng bộ lọc tùy chọn gồm `author`, `since`, `until` (định dạng UTC ISO-8601).
     * - Đầu ra: Mảng gồm `items` (danh sách commit đã chuẩn hóa), `hasNext` (true nếu có thể
     *   còn trang sau), và `ref` (mã SHA neo hoặc ref đang dùng).
     *
     * Gọi đến đâu:
     * - Gọi `BranchRepository::validateName($ref)` để kiểm tra tên ref hợp lệ.
     * - Gọi `$this->access->open($owner, $repo)` và `$this->access->get(...)`.
     * - Gọi `CommitData::normalize(...)` để chuẩn hóa commit neo và từng commit trong danh sách.
     * - Ném `App\GitHub\GitHubException` khi dữ liệu đầu vào sai (400) hoặc dữ liệu GitHub lỗi (502).
     *
     * Cách hoạt động:
     * - Bước 1: Kiểm tra `$ref`, `$page` (1..10000), và `$path` (không quá 4096 byte, không chứa
     *   ký tự điều khiển/dấu `\`, không bắt đầu bằng `/`, không chứa `.` hoặc `..`).
     * - Bước 2: Kiểm tra bộ lọc `author` (khớp tên tài khoản GitHub hoặc dạng `[bot]`) và hai mốc
     *   thời gian `since`/`until` (đúng định dạng `YYYY-MM-DDTHH:MM:SSZ` UTC, `since <= until`).
     * - Bước 3: Mở `$scope` của kho. Nếu đang tải trang 1 bằng tên nhánh (chưa phải mã SHA), gọi
     *   API lấy 1 commit đầu nhánh để chốt SHA làm mốc neo chống xô lệch khi phân trang.
     * - Bước 4: Gọi API `commits?...` lấy 30 mục. Nếu GitHub báo "Git Repository is empty" và
     *   dung lượng kho bằng 0 thì trả về mảng rỗng êm đẹp thay vì lỗi.
     * - Bước 5: Chuẩn hóa toàn bộ danh sách commit qua `CommitData::normalize` và trả kết quả.
     */
    public function run(string $owner, string $repo, string $ref, string $path = '', int $page = 1, array $filters = []): array
    {
        BranchRepository::validateName($ref);
        // Kiểm tra an toàn cho số trang và đường dẫn tệp (chặn ký tự điều khiển, dấu gạch ngược, đường dẫn tuyệt đối và ../.)
        if ($page < 1 || $page > 10000 || strlen($path) > 4096 || preg_match('/[\x00-\x1f\x7f\\\\]/u', $path) !== 0
            || str_starts_with($path, '/') || array_intersect(explode('/', $path), ['.', '..'])) {
            throw new GitHubException('Đường dẫn hoặc trang lịch sử commit không hợp lệ.', 400);
        }
        $query = ['sha' => $ref, 'path' => $path, 'page' => $page, 'per_page' => 30];
        $author = $filters['author'] ?? '';
        // Kiểm tra tên tài khoản tác giả theo quy tắc username của GitHub (hỗ trợ cả tài khoản bot kết thúc bằng [bot])
        if (!is_string($author) || strlen($author) > 100 || ($author !== '' && !preg_match('/\A[a-z0-9][a-z0-9-]*(?:\[bot\])?\z/i', $author))) throw new GitHubException('Tài khoản lọc commit không hợp lệ.', 400);
        if ($author !== '') $query['author'] = $author;
        // Kiểm tra định dạng nghiêm ngặt của mốc thời gian UTC (ví dụ: 2026-01-31T12:00:00Z)
        foreach (['since', 'until'] as $field) {
            $value = $filters[$field] ?? '';
            if (!is_string($value)) throw new GitHubException('Mốc thời gian lọc commit không hợp lệ.', 400);
            if ($value === '') continue;
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));
            // Format ngược lại để chắc chắn không có ngày vô lý như 2026-02-31 bị PHP tự cộng dồn sang tháng 3
            if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $value) throw new GitHubException('Mốc thời gian lọc commit không hợp lệ.', 400);
            $query[$field] = $value;
        }
        if (isset($query['since'], $query['until']) && $query['since'] > $query['until']) throw new GitHubException('Ngày bắt đầu phải trước ngày kết thúc.', 400);
        $scope = $this->access->open($owner, $repo);
        try {
            // Ở trang 1, nếu người dùng truyền tên nhánh (không phải SHA), chốt lại SHA đỉnh nhánh để các trang sau không bị trôi
            if ($page === 1 && !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/i', $ref)) {
                $anchor = $this->access->get($scope, 'commits/' . rawurlencode($ref) . '?per_page=1');
                $query['sha'] = CommitData::normalize($anchor)['sha'];
            }
            $items = $this->access->get($scope, 'commits?' . http_build_query($query));
        } catch (GitHubException $error) {
            // Kho mới tạo hoàn toàn trống (size = 0) sẽ bị GitHub báo lỗi "Git Repository is empty" -> coi là danh sách rỗng
            if ($error->status !== 502 || !str_contains($error->getMessage(), 'Git Repository is empty') || ($scope['metadata']['size'] ?? null) !== 0) throw $error;
            return ['items' => [], 'hasNext' => false, 'ref' => $ref];
        }
        if (!array_is_list($items)) throw new GitHubException('GitHub trả về danh sách commit không hợp lệ.', 502);
        $commits = array_map(CommitData::normalize(...), $items);
        return ['items' => $commits, 'hasNext' => count($items) === 30, 'ref' => $query['sha']];
    }
}
