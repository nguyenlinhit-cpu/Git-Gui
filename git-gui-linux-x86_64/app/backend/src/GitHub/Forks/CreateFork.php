<?php
/**
 * Làm gì: Tạo hoặc tìm lại bản sao kho GitHub của người khác để tránh tạo trùng khi thử lại.
 * Dùng đến:
 * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
 * - backend/src/GitHub/Forks/ForkInput.php: kiểm tra tên tài khoản, tên kho mới và phần mô tả khi tạo bản sao kho.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 */


declare(strict_types=1);


namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class CreateFork
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo hoặc tìm lại bản sao kho GitHub của người khác để tránh tạo trùng khi thử lại.
     */
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    /**
     * Làm gì: Tạo hoặc tìm lại bản sao kho GitHub của người khác để tránh tạo trùng khi thử lại.
     * Cách làm:
     * 1. Xác định kho và những thông tin cần xử lý.
     * 2. Tạo hoặc tìm lại bản sao kho GitHub của người khác để tránh tạo trùng khi thử lại.
     * 3. Gom kết quả cho nơi gọi hoặc báo lỗi nếu thao tác không thể hoàn tất.
     * Dùng đến:
     * - backend/src/GitHub/Forks/ForkInput.php: kiểm tra tên tài khoản, tên kho mới và phần mô tả khi tạo bản sao kho.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Forks/ForkRepository.php: đọc quyền sao chép kho, tạo bản sao và kiểm tra khi kho mới đã sẵn sàng.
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
