<?php

declare(strict_types=1);

/**
 * CHỨC NĂNG CỦA FILE:
 * - File này chuẩn bị toàn bộ DỮ LIỆU KHỞI TẠO CHO HỘP THOẠI FORK (Fork Dialog) trước khi người dùng bấm tạo fork.
 * - Khi người dùng bấm nút "Fork" trên một repository của người khác, file này tải danh sách tài khoản/tổ chức đích mà người dùng có thể chọn fork về, cùng với các giá trị điền sẵn từ repo nguồn (tên repo mặc định, mô tả hiện tại, trạng thái công khai/riêng tư, và tên nhánh mặc định).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ lớp điều phối/API backend khi giao diện mở modal/hộp thoại tùy chọn Fork cho một repository.
 * - Gọi tới `ForkRepository::open()` (để kiểm tra repo cho phép fork và lấy metadata nguồn) và `ForkRepository::destinations()` (để lấy danh sách nơi nhận fork cùng cảnh báo nếu không tải được tổ chức).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở và xác minh repository nguồn có thể fork được qua `ForkRepository::open()`.
 * 2. Lấy danh sách tài khoản cá nhân + các tổ chức đích hợp lệ qua `ForkRepository::destinations()`.
 * 3. Ghép kết quả đó với thông tin tóm tắt của repo nguồn (`owner`, `name`, `description`, `private`, `defaultBranch`) để giao diện điền sẵn vào form.
 */
namespace App\GitHub\Forks;

final class GetForkOptions
{
    /**
     * Chức năng: Khởi tạo dịch vụ lấy các tùy chọn trước khi fork repository.
     * Đầu vào / Đầu ra:
     * - Đầu vào: `$repository` - đối tượng `ForkRepository` dùng để giao tiếp GitHub API (mặc định tạo mới).
     * - Đầu ra: Không trả về giá trị; lưu `$repository` vào thuộc tính chỉ đọc.
     * Gọi đến đâu: Sử dụng `App\GitHub\Forks\ForkRepository`.
     * Cách hoạt động:
     * - Bước 1: Lưu đối tượng `$repository` để dùng trong hàm `run()`.
     */
    public function __construct(private readonly ForkRepository $repository = new ForkRepository()) {}

    /**
     * Chức năng: Tải danh sách tài khoản/tổ chức đích có thể fork về cùng thông tin điền sẵn từ repository nguồn.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + `$owner`: Chủ sở hữu repository nguồn.
     *   + `$repo`: Tên repository nguồn.
     * - Đầu ra: Mảng gồm:
     *   + `owners`: Danh sách tài khoản cá nhân và các tổ chức đích hợp lệ.
     *   + `warning`: Cảnh báo nếu không đọc được danh sách tổ chức (hoặc `null`).
     *   + `source`: Thông tin repo nguồn để điền sẵn trên form (`owner`, `name`, `description`, `private`, `defaultBranch`).
     * Gọi đến đâu:
     * - `ForkRepository::open()` để xác minh quyền fork và tải metadata nguồn.
     * - `ForkRepository::destinations()` để lấy danh sách đích nhận fork.
     * Cách hoạt động:
     * - Bước 1: Mở repository nguồn bằng `$this->repository->open($owner, $repo)` (tự động chặn nếu là repo của chính mình hoặc repo không cho phép fork).
     * - Bước 2: Lấy danh sách tài khoản/tổ chức đích qua `$this->repository->destinations($scope)`.
     * - Bước 3: Trích xuất an toàn các trường thông tin nguồn (`owner`, `name`, `description`, `private`, `defaultBranch` mặc định `'main'`) rồi gộp chung vào mảng kết quả trả về cho giao diện.
     */
    public function run(string $owner, string $repo): array
    {
        $scope = $this->repository->open($owner, $repo);
        $source = $scope['metadata'];
        // Gộp danh sách tài khoản/tổ chức đích (owners, warning) với thông tin repo nguồn để frontend điền sẵn vào hộp thoại Fork.
        return $this->repository->destinations($scope) + ['source' => ['owner' => $scope['sourceOwner'], 'name' => $source['name'] ?? $repo,
            'description' => is_string($source['description'] ?? null) ? $source['description'] : '', 'private' => !empty($source['private']),
            'defaultBranch' => is_string($source['default_branch'] ?? null) ? $source['default_branch'] : 'main']];
    }
}
