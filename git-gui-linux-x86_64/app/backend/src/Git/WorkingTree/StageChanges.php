<?php
/**
 * Làm gì: Đưa những thay đổi được chọn vào danh sách chuẩn bị tạo bản lưu Git.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 */


declare(strict_types=1);

namespace App\Git\WorkingTree;

use App\Git\GitException;
use App\Git\GitRepository;


final class StageChanges
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đưa những thay đổi được chọn vào danh sách chuẩn bị tạo bản lưu Git.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Đưa những thay đổi được chọn vào danh sách chuẩn bị tạo bản lưu Git.
     * Cách làm:
     * 1. Kiểm tra mọi phần tử trong paths đều là chuỗi hợp lệ và thống nhất cách viết lại chỉ số mảng.
     * 2. Xác định chế độ (all ưu tiên cao nhất -> update -> paths) và dựng mảng thông tin đưa vào args; nếu không có gì được chọn thì ném phần hỗ trợ tương ứng.
     * 3. Nếu có paths, thêm dấu phân tách '--' rồi mới nối từng đường dẫn (tránh tên tệp bắt đầu bằng - bị hiểu nhầm là tùy chọn).
     * 4. Chạy lệnh bằng và đưa ra kết quả thành công.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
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
