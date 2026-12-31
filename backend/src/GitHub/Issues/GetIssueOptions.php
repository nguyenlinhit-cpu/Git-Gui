<?php

declare(strict_types=1);

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - File này gom toàn bộ các TÙY CHỌN VÀ QUYỀN HẠN cần thiết cho màn hình quản lý
 *   Issue của một kho GitHub: danh sách nhãn (`labels`), người có thể giao việc
 *   (`assignees`), loại issue (`types`), trạng thái kế hoạch (`statuses`), thông tin
 *   người đang đăng nhập (`viewer`) và các quyền thao tác (`canCreate`,
 *   `canConfigure`, `canManageLabels`).
 * - Giống như "bộ công cụ chuẩn bị sẵn" để giao diện biết hiển thị những nút nào,
 *   cho phép chọn nhãn/người phụ trách nào và có bật tính năng loại/trạng thái issue không.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: controller / endpoint API lấy tùy chọn issue trên backend.
 * - Gọi tới:
 *   + `IssueRepository::open()` để xác thực kho và lấy thông tin quyền ghi/archived.
 *   + `$this->repository->access->all()` cho `labels`, `assignees` và `get()` cho
 *     `issue-types`, `planning-statuses`.
 *   + `App\GitHub\Labels\LabelInput::normalize()` để chuẩn hóa từng nhãn.
 *   + `App\GitHub\GitHubException` khi gặp lỗi xác thực 401 hoặc dữ liệu sai.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở `$scope` của kho và dựng khung kết quả mặc định kèm các cờ quyền hạn.
 * 2. Lần lượt tải 4 nhóm tùy chọn: `labels`, `assignees`, `types`, `statuses`.
 * 3. Chuẩn hóa dữ liệu từng nhóm và bật cờ sẵn sàng (`labelsReady`, `assigneesReady`,
 *    `statusesSupported`, `typesSupported`).
 * 4. Xử lý lỗi linh hoạt: lỗi 401 ném ngay; lỗi 404 của `types`/`statuses` được bỏ qua
 *    êm (vì không phải kho nào cũng bật tính năng này); lỗi khác ghi vào `warnings`.
 * ============================================================================
 */
namespace App\GitHub\Issues;
use App\GitHub\GitHubException;
use App\GitHub\Labels\LabelInput;

final class GetIssueOptions
{
    /**
     * Chức năng:
     * - Khởi tạo đối tượng `GetIssueOptions` với kho tiện ích `IssueRepository`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` (tùy chọn, mặc định tạo mới `IssueRepository`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo).
     *
     * Gọi đến đâu:
     * - Lưu `App\GitHub\Issues\IssueRepository` vào thuộc tính `$this->repository`.
     *
     * Cách hoạt động:
     * - Bước 1: Lưu `$repository` vào thuộc tính chỉ đọc để hàm `run()` gọi các API tùy chọn.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Chức năng:
     * - Tải đầy đủ danh sách nhãn, người được gán, loại issue, trạng thái lập kế hoạch
     *   và các cờ quyền hạn của người dùng hiện tại đối với kho `$owner/$repo`.
     *
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: tên chủ sở hữu kho GitHub.
     *   + `$repo`: tên kho lưu trữ.
     * - Đầu ra: Mảng chứa `labels`, `assignees`, `types`, `statuses`, các cờ trạng thái
     *   (`labelsReady`, `assigneesReady`, `statusesSupported`, `typesSupported`), `warnings`,
     *   `viewer`, `canCreate`, `canConfigure`, `canManageLabels`.
     *
     * Gọi đến đâu:
     * - Gọi `$this->repository->open($owner, $repo)` để lấy `$scope`.
     * - Gọi `$this->repository->access->all($scope, 'labels'|'assignees')` và
     *   `$this->repository->access->get($scope, 'issue-types'|'planning-statuses')`.
     * - Gọi `LabelInput::normalize(...)` để chuẩn hóa danh sách nhãn.
     * - Ném `App\GitHub\GitHubException` nếu gặp lỗi 401 hoặc dữ liệu API không phải dạng danh sách.
     *
     * Cách hoạt động:
     * - Bước 1: Mở `$scope`, khởi tạo mảng `$result` với các quyền cơ bản (`canCreate` dựa trên
     *   kho chưa bị archived, `canConfigure`/`canManageLabels` dựa trên `canWrite`).
     * - Bước 2: Lặp qua 4 mục (`labels`, `assignees`, `types`, `statuses`) và gọi API tương ứng.
     * - Bước 3: Chuẩn hóa dữ liệu cho từng loại:
     *   + `labels`: chuẩn hóa bằng `LabelInput::normalize` và đặt `labelsReady = true`.
     *   + `assignees`: trích lọc tên đăng nhập `login` dạng chuỗi và đặt `assigneesReady = true`.
     *   + `statuses`: giao với danh sách 5 trạng thái chuẩn (luôn bổ sung `'Draft'`) và đặt `statusesSupported = true`.
     *   + `types`: chỉ giữ các loại đang bật (`is_enabled !== false`) gồm `name`, `description` và đặt `typesSupported = true`.
     * - Bước 4: Bắt ngoại lệ từng mục: lỗi 401 ném ra ngay; lỗi 404 với `types`/`statuses` nghĩa là
     *   kho không bật tính năng đó nên bỏ qua nhẹ nhàng; các lỗi khác thêm vào `warnings`.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        // Khởi tạo sẵn cấu trúc trả về cùng các cờ quyền thao tác dựa trên metadata của kho
        $result = ['labels' => [], 'assignees' => [], 'types' => [], 'labelsReady' => false, 'assigneesReady' => false,
            'statuses' => [], 'statusesSupported' => false, 'typesSupported' => false, 'warnings' => [], 'viewer' => $scope['viewer'], 'canCreate' => empty($scope['metadata']['archived']),
            'canConfigure' => $scope['canWrite'], 'canManageLabels' => $scope['canWrite']];
        foreach (['labels', 'assignees', 'types', 'statuses'] as $field) {
            try {
                // Nhãn và người phụ trách có thể phân nhiều trang nên dùng all(); types và statuses gọi trực tiếp bằng get()
                $items = in_array($field, ['types', 'statuses'], true) ? $this->repository->access->get($scope, $field === 'types' ? 'issue-types' : 'planning-statuses') : $this->repository->access->all($scope, $field);
                if (!array_is_list($items)) throw new GitHubException('Danh sách lựa chọn ' . $field . ' không hợp lệ.', 502);
                if ($field === 'labels') {
                    $result['labels'] = array_map(LabelInput::normalize(...), $items);
                    $result['labelsReady'] = true;
                } elseif ($field === 'assignees') {
                    $result['assignees'] = array_values(array_filter(array_column($items, 'login'), 'is_string'));
                    $result['assigneesReady'] = true;
                } elseif ($field === 'statuses') {
                    // Giữ đúng thứ tự 5 trạng thái chuẩn mà ứng dụng hỗ trợ và luôn cho phép 'Draft'
                    $result['statuses'] = array_values(array_intersect(['Draft', 'Backlog', 'Todo', 'In progress', 'In review'], array_merge(['Draft'], array_column($items, 'name'))));
                    $result['statusesSupported'] = true;
                } else {
                    // Chỉ giữ các loại issue hợp lệ và chưa bị tắt (is_enabled !== false)
                    $result['types'] = array_values(array_map(static fn ($item) => ['name' => $item['name'], 'description' => $item['description'] ?? ''],
                        array_filter($items, static fn ($item) => is_array($item) && is_string($item['name'] ?? null) && ($item['is_enabled'] ?? true) !== false)));
                    $result['typesSupported'] = true;
                }
            } catch (GitHubException $error) {
                // Hết phiên đăng nhập (401) phải báo ngay
                if ($error->status === 401) throw $error;
                // Không phải kho nào cũng có tính năng issue-types hoặc planning-statuses -> 404 là bình thường, bỏ qua
                if (in_array($field, ['types', 'statuses'], true) && $error->status === 404) continue;
                $result['warnings'][] = 'Không tải được ' . $field . ': ' . $error->getMessage();
            }
        }
        return $result;
    }
}
