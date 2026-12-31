<?php

declare(strict_types=1);

namespace App\Git\WorkingTree;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Add / Stage" (`git add`) — đưa các file vừa chỉnh sửa,
 *   tạo mới hoặc xóa vào "khu chờ commit" (staging area / index).
 *   Hãy tưởng tượng việc commit giống như đóng thùng gửi hàng:
 *     1. `StageChanges` (`git add`) = nhặt những món đồ muốn gửi bỏ vào thùng.
 *     2. `CreateCommit` (`git commit`) = dán băng keo, ghi nhãn và gửi vào lịch sử.
 *   Hỗ trợ 3 chế độ: add tất cả (`-A`), chỉ cập nhật file đã theo dõi (`-u`), hoặc
 *   add đích danh một danh sách đường dẫn file cụ thể.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/add`) khi người dùng bấm Stage file
 *     hoặc "Stage tất cả", và được gọi từ `InitializeRepository::runWithAddAll()`.
 *   - Gọi tới `GitRepository::assertPath()` để kiểm tra an toàn từng tên file và
 *     `GitRepository::runOrFail()` để chạy lệnh `git add ...`.
 *   - Ném `GitException` khi tham số không hợp lệ hoặc lệnh `git add` thất bại.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Xác nhận mọi phần tử trong `$paths` đều là chuỗi hợp lệ (không rỗng, không NUL).
 *   2. Chọn chế độ theo thứ tự ưu tiên: `$all` (`git add -A`) -> `$update` (`git add -u`)
 *      -> `$paths` (`git add -- <files>`). Nếu cả 3 đều trống thì báo lỗi.
 *   3. Chạy lệnh qua `GitRepository::runOrFail()` và trả về thông tin kết quả.
 * =============================================================================
 */
final class StageChanges
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ stage (add) thay đổi gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang thao tác.
     *   - Đầu ra: Đối tượng `StageChanges` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để thực thi các lệnh `git add`.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Đưa các thay đổi trong thư mục làm việc vào khu chờ commit (staging area) theo
     *   một trong 3 chế độ: toàn bộ (`$all`), chỉ file đã theo dõi (`$update`), hoặc theo danh sách `$paths`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $paths  (list<string>): Danh sách đường dẫn file/thư mục cần add (có thể rỗng nếu bật `$all` hoặc `$update`).
     *       + $all    (bool): `true` = chạy `git add -A` (stage mọi thay đổi gồm thêm mới, sửa và xóa).
     *       + $update (bool): `true` = chạy `git add -u` (chỉ stage sửa/xóa của file đã theo dõi, bỏ qua file mới).
     *   - Đầu ra: (array) Gồm `'ok'` (`true`), `'mode'` (`'all'|'update'|'paths'`), `'paths'`, và `'output'` (stdout của Git).
     *   - Ngoại lệ: Ném `GitException` nếu phần tử trong `$paths` không phải chuỗi hợp lệ, không chọn chế độ/file nào, hoặc `git add` lỗi.
     *
     * Gọi đến đâu:
     *   - Gọi `GitRepository::assertPath()` cho từng đường dẫn trong `$paths`.
     *   - Gọi `$this->repository->runOrFail($args)` (chạy `git add [-A|-u] [-- <paths...>]`).
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra mọi phần tử trong `$paths` đều là chuỗi hợp lệ và chuẩn hóa lại chỉ số mảng.
     *   - Bước 2: Xác định chế độ (`all` ưu tiên cao nhất -> `update` -> `paths`) và dựng mảng tham số `$args`; nếu không có gì được chọn thì ném `GitException`.
     *   - Bước 3: Nếu có `$paths`, thêm dấu phân tách `'--'` rồi mới nối từng đường dẫn (tránh tên file bắt đầu bằng `-` bị hiểu nhầm là tùy chọn).
     *   - Bước 4: Chạy lệnh bằng `runOrFail()` và trả về kết quả thành công.
     *
     * @param list<string> $paths Danh sách tên file cần add.
     * @return array Kết quả: ok, cách đã dùng (mode), các file đã yêu cầu, chữ git in ra.
     * @return array{ok: bool, mode: string, paths: list<string>, output: string}
     * @throws GitException
     */
    public function run(array $paths = [], bool $all = false, bool $update = false): array
    {
        // Bước 1: kiểm tra từng tên file người dùng gửi lên có hợp lệ không.
        foreach ($paths as $path) {
            if (!is_string($path)) {
                throw new GitException('Danh sách path add chỉ chứa chuỗi.');
            }
            GitRepository::assertPath($path, 'Path add');
        }
        /** @var list<string> $paths */
        $paths = array_values($paths);

        // Bước 2: chọn cách add và dựng lệnh git tương ứng.
        if ($all) {
            $mode = 'all';
            $args = ['add', '-A'];
        } elseif ($update) {
            $mode = 'update';
            $args = ['add', '-u'];
        } elseif ($paths !== []) {
            $mode = 'paths';
            $args = ['add'];
        } else {
            throw new GitException('Hãy truyền ít nhất một path, hoặc dùng all/update.');
        }

        // Bước 3: nối tên file vào cuối lệnh. Dấu '--' báo cho git: "từ đây trở đi đều là tên file",
        // để file tên kiểu "-abc" không bị hiểu nhầm thành tùy chọn của lệnh.
        if ($paths !== []) {
            $args[] = '--';
            foreach ($paths as $path) {
                $args[] = $path;
            }
        }

        // Bước 4: chạy lệnh (git báo lỗi thì dừng và báo lỗi), rồi trả kết quả.
        $result = $this->repository->runOrFail($args);

        return [
            'ok' => true,
            'mode' => $mode,
            'paths' => $paths,
            'output' => trim($result->stdout),
        ];
    }
}
