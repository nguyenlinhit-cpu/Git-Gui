<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này thực hiện KIỂM TRA TIẾN ĐỘ SẴN SÀNG CỦA BẢN FORK (POLLING FORK STATUS) ngay sau khi người dùng vừa tạo fork mới.
 * - Vì GitHub tạo bản sao repository theo cơ chế chạy nền (bất đồng bộ) nên có thể mất vài giây mới sao chép xong mã nguồn; giao diện sẽ gọi định kỳ vào file này để biết chính xác khi nào fork đã sẵn sàng mở ra làm việc, đồng thời đảm bảo repo đích không bị thay đổi sang một repo khác ID.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi định kỳ từ lớp điều phối/API backend sau khi `CreateFork` trả về kết quả tạo fork mới (`existing = false`).
 * - Gọi tới `ForkInput::login()` và `ForkInput::name()` để kiểm tra đầu vào.
 * - Gọi tới `ForkRepository` gồm: `open()` (mở repo nguồn), `find()` (tìm repo fork đích), `target()` (xác minh đúng fork của nguồn), và `ready()` (kiểm tra nhánh mặc định đã có commit chưa).
 * - Sử dụng `App\GitHub\GitHubException` khi ID không hợp lệ (400) hoặc ID repo đích bị sai lệch (409).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Xác thực tài khoản đích (`destination`), tên fork (`name`) và mã `$id` (phải `>= 1`).
 * 2. Mở repo nguồn và tìm kiếm repo đích trên GitHub; nếu chưa xuất hiện (404) thì trả về `['ready' => false]`.
 * 3. Xác minh repo đích đúng là fork thuộc mạng lưới repo nguồn (`target()`) và có `id` khớp đúng với `$id` lúc mới tạo (nếu lệch ID -> báo lỗi 409 để không mở nhầm repo khác).
 * 4. Gọi `ready()` kiểm tra nhánh mặc định của fork đã sẵn sàng chưa và trả về `['ready' => bool, 'repository' => $target]`.
 */
namespace App\GitHub\Forks;
use App\GitHub\GitHubException;

final class GetForkStatus
{
    /**
     * Chức năng: Khởi tạo dịch vụ kiểm tra trạng thái sẵn sàng của bản fork trên GitHub.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `ForkRepository` dùng để truy vấn GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Forks\ForkRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` để sử dụng trong hàm `run()`.
     */
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    /**
     * Chức năng: Kiểm tra bản fork tại `$destination/$name` (có mã định danh `$id`) đã được GitHub khởi tạo xong và sẵn sàng để mở hay chưa.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository nguồn.
     *   + `$repo`: Tên repository nguồn.
     *   + `$destination`: Tài khoản cá nhân hoặc tổ chức chứa bản fork.
     *   + `$name`: Tên repository fork.
     *   + `$id`: Mã ID số nguyên dương của bản fork nhận được lúc `CreateFork` vừa tạo.
     * - Đầu ra:
     *   + `['ready' => false]` nếu bản fork chưa xuất hiện trên GitHub API.
     *   + `['ready' => bool, 'repository' => array]` nếu fork đã xuất hiện, trong đó `ready = true` khi nhánh mặc định đã có commit và có thể mở/clone ngay.
     * Gọi đến đâu:
     * - `ForkInput::login()` và `ForkInput::name()` để kiểm tra đầu vào.
     * - `ForkRepository::open()`, `ForkRepository::find()`, `ForkRepository::target()`, `ForkRepository::ready()`.
     * - Ném `GitHubException` (400 nếu `$id < 1`, 409 nếu ID của repo ở đích không khớp với fork vừa tạo).
     * Cách hoạt động:
     * - Bước 1: Kiểm tra tính hợp lệ của `$destination`, `$name` và đảm bảo `$id >= 1`.
     * - Bước 2: Mở repo nguồn bằng `open($owner, $repo)` để lấy token và thông tin mạng lưới fork.
     * - Bước 3: Tìm repo đích bằng `find($scope, $destination, $name)`; nếu trả `null` (chưa tạo xong) thì báo ngay `['ready' => false]`.
     * - Bước 4: Xác minh repo tìm được đúng là fork của repo nguồn bằng `target()`, rồi kiểm tra `$target['id'] === $id` (chặn trường hợp repo đích bị xóa và thay bằng một repo khác trong lúc đang chờ).
     * - Bước 5: Gọi `ready($scope, $target)` để kiểm tra nhánh mặc định đã có dữ liệu Git hay chưa và trả kết quả cho giao diện.
     */
    public function run(string $owner, string $repo, string $destination, string $name, int $id): array
    {
        $destination = ForkInput::login($destination);
        $name = ForkInput::name($name);
        if ($id < 1) throw new GitHubException('ID fork không hợp lệ.', 400);
        $scope = $this->repository->open($owner, $repo);
        // Nếu GitHub chưa kịp tạo xong trang repository đích (404), báo chưa sẵn sàng để frontend tiếp tục chờ.
        $raw = $this->repository->find($scope, $destination, $name);
        if ($raw === null) return ['ready' => false];
        $target = $this->repository->target($raw, $scope, $destination, $name);
        // Đảm bảo ID repository đích khớp tuyệt đối với ID fork vừa tạo, tránh mở nhầm repo khác nếu có thay đổi bất ngờ.
        if ($target['id'] !== $id) throw new GitHubException('Repository đích đã thay đổi. Không mở repo không khớp fork vừa tạo.', 409);
        return ['ready' => $this->repository->ready($scope, $target), 'repository' => $target];
    }
}
