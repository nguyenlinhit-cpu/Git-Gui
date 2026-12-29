<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này xử lý nghiệp vụ TẠO BẢN SAO (FORK) của một repository người khác về tài khoản cá nhân hoặc một tổ chức (Organization) mà người dùng đang là thành viên hoạt động.
 * - Ngoài việc tạo fork mới, file còn xử lý thông minh nhiều tình huống thực tế: kiểm tra quyền ở tài khoản đích, phát hiện nếu fork đó đã tồn tại sẵn để tái sử dụng an toàn (không ghi đè repo khác tên trùng), và tự động cập nhật mô tả mới (nếu người dùng sửa mô tả mà bước cập nhật mô tả thất bại, hệ thống vẫn báo tạo fork thành công kèm một cảnh báo nhẹ).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi người dùng điền form Fork và bấm xác nhận tạo fork trên giao diện GitHub.
 * - Gọi tới `ForkInput` để kiểm tra đầu vào (`destination`, `name`, `description`).
 * - Gọi tới `ForkRepository` để mở repo nguồn (`open()`), kiểm tra danh sách nơi nhận hợp lệ (`destinations()`), tìm repo trùng tên (`find()`), xác minh tính đúng đắn của fork (`target()`), gửi lệnh tạo fork (`create()`), và cập nhật mô tả (`describe()`).
 * - Sử dụng `App\GitHub\GitHubException` khi không có quyền ở nơi nhận (403) hoặc khi bắt lỗi bước cập nhật mô tả.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Kiểm tra tính hợp lệ của tài khoản đích (`destination`), tên fork (`name`) và mô tả (`description`).
 * 2. Mở repo nguồn và kiểm tra repo cho phép fork, đồng thời lấy danh sách tài khoản/tổ chức đích mà người dùng được phép fork về.
 * 3. Đối chiếu tài khoản đích trong danh sách hợp lệ (nếu không thuộc danh sách -> báo lỗi 403).
 * 4. Kiểm tra xem ở nơi đích đã có sẵn repo cùng tên hay chưa: nếu có và đúng là fork của cùng repo nguồn -> trả về ngay với `existing = true`; nếu là repo khác không liên quan -> `target()` sẽ chặn với lỗi 409.
 * 5. Gửi lệnh tạo fork lên GitHub (`POST repos/{owner}/{repo}/forks`), kiểm tra kết quả trả về.
 * 6. Nếu người dùng nhập mô tả khác mô tả gốc, gọi `PATCH` để cập nhật mô tả; nếu lỗi chỉ ghi nhận vào `warning` và ghi log chứ không làm hỏng kết quả tạo fork.
 */
namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class CreateFork
{
    /**
     * Chức năng: Khởi tạo dịch vụ tạo fork repository trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `ForkRepository` phụ trách giao tiếp với GitHub API cho tính năng fork (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Forks\ForkRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` để dùng trong hàm `run()`.
     */
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    /**
     * Chức năng: Thực hiện tạo fork từ repository `$owner/$repo` sang tài khoản/tổ chức `$destination` với tên `$name`, mô tả `$description` và tùy chọn chỉ sao chép nhánh mặc định hay toàn bộ nhánh.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository nguồn.
     *   + `$repo`: Tên repository nguồn.
     *   + `$destination`: Username tài khoản cá nhân hoặc tổ chức đích muốn nhận fork.
     *   + `$name`: Tên repository fork muốn đặt ở nơi đích.
     *   + `$description`: Mô tả cho repository fork.
     *   + `$defaultBranchOnly`: `true` nếu chỉ sao chép nhánh mặc định, `false` nếu sao chép toàn bộ các nhánh.
     * - Đầu ra: Mảng `['repository' => array, 'existing' => bool, 'warning' => ?string]`:
     *   + `repository`: Thông tin fork (`id`, `owner`, `name`, `defaultBranch`).
     *   + `existing`: `true` nếu fork này đã tồn tại sẵn từ trước, `false` nếu vừa tạo mới.
     *   + `warning`: Thông báo cảnh báo nếu fork tạo xong nhưng bước cập nhật mô tả bị lỗi (ngược lại là `null`).
     * Gọi đến đâu:
     * - `ForkInput::login()`, `ForkInput::name()`, `ForkInput::description()`.
     * - `ForkRepository::open()`, `ForkRepository::destinations()`, `ForkRepository::find()`, `ForkRepository::target()`, `ForkRepository::create()`, `ForkRepository::describe()`.
     * - `error_log()` ghi log máy chủ nếu cập nhật mô tả thất bại.
     * - Ném `GitHubException` (403) nếu tài khoản đích không hợp lệ/không có quyền.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra và chuẩn hóa 3 đầu vào (`destination`, `name`, `description`) bằng `ForkInput`.
     * - Bước 2: Mở repo nguồn (`open()`) để đảm bảo repo tồn tại, không phải của chính mình và cho phép fork.
     * - Bước 3: Lấy danh sách tài khoản/tổ chức đích hợp lệ (`destinations()`) và đối chiếu `$destination` (không phân biệt hoa/thường); nếu không có mặt -> báo lỗi 403.
     * - Bước 4: Kiểm tra repo đích đã tồn tại chưa (`find()`). Nếu đã tồn tại, gọi `target()` để xác nhận đúng là fork cùng mạng lưới của repo nguồn (tránh đụng repo khác trùng tên) rồi trả về ngay với `existing = true`.
     * - Bước 5: Tạo payload chứa `name` và `default_branch_only`; nếu nơi đích là tổ chức (`type === 'Organization'`), bổ sung thêm trường `organization`.
     * - Bước 6: Gọi `create()` để GitHub tiếp nhận yêu cầu tạo fork (HTTP 202), rồi xác minh thông tin fork vừa tạo bằng `target(..., checkNetwork: false)` (vì GitHub tạo fork bất đồng bộ nên trường `parent`/`source` có thể chưa sẵn sàng ngay ở phản hồi 202).
     * - Bước 7: Nếu mô tả người dùng nhập khác với mô tả repo nguồn, thử gọi `describe()` để cập nhật; nếu bước này gặp lỗi, bắt ngoại lệ và đưa vào `$warning` để người dùng vẫn nhận được fork vừa tạo.
     */
    public function run(string $owner, string $repo, string $destination, string $name, string $description, bool $defaultBranchOnly): array
    {
        $destination = ForkInput::login($destination);
        $name = ForkInput::name($name);
        $description = ForkInput::description($description);
        $scope = $this->repository->open($owner, $repo);
        $options = $this->repository->destinations($scope);
        // Đối chiếu tài khoản/tổ chức đích trong danh sách các đích mà người dùng thực sự có quyền fork về.
        $selected = null;
        foreach ($options['owners'] as $candidate) if (strcasecmp($candidate['login'], $destination) === 0) $selected = $candidate;
        if ($selected === null) throw new GitHubException('Bạn không có tư cách thành viên hoạt động ở tài khoản/tổ chức đích, hoặc chưa có quyền đọc danh sách tổ chức.', 403);
        $destination = $selected['login'];
        // Nếu đích đã có sẵn một repo trùng tên: xác minh nó đúng là fork của repo nguồn rồi trả về (không tạo đè hay phá repo có sẵn).
        $existing = $this->repository->find($scope, $destination, $name);
        if ($existing !== null) return ['repository' => $this->repository->target($existing, $scope, $destination, $name), 'existing' => true, 'warning' => null];
        $payload = ['name' => $name, 'default_branch_only' => $defaultBranchOnly];
        // Chỉ truyền tham số 'organization' khi fork về một tổ chức; nếu fork về tài khoản cá nhân thì bỏ qua trường này.
        if ($selected['type'] === 'Organization') $payload['organization'] = $destination;
        $raw = $this->repository->create($scope, $payload);
        // Truyền checkNetwork=false vì phản hồi HTTP 202 (bất đồng bộ) từ GitHub có thể chưa kịp điền đầy đủ thông tin parent/source.
        $target = $this->repository->target($raw, $scope, $destination, $name, false);
        $warning = null;
        // Nếu người dùng tùy chỉnh mô tả khác với repo nguồn, thử cập nhật mô tả; lỗi ở bước phụ này chỉ sinh cảnh báo chứ không hủy kết quả fork.
        if ($description !== trim((string) ($scope['metadata']['description'] ?? ''))) {
            try { $this->repository->describe($scope, $target, $description); }
            catch (GitHubException $error) {
                $warning = 'Fork đã được tạo nhưng chưa cập nhật được mô tả: ' . $error->getMessage();
                error_log('Git GUI: Fork description update failed (HTTP ' . $error->status . ').');
            }
        }
        return ['repository' => $target, 'existing' => false, 'warning' => $warning];
    }
}
