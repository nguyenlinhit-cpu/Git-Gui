<?php

declare(strict_types=1);

namespace App\Git\WorkingTree;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * CHỨC NĂNG "ADD" (`git add`): đưa thay đổi vào "khu chờ commit".
 *
 * Commit trong git gồm 2 bước, giống gửi bưu kiện:
 *   1. `git add`   = bỏ đồ vào thùng (chọn những thay đổi muốn lưu).
 *   2. `git commit`= dán nhãn và gửi đi (lưu vĩnh viễn vào lịch sử).
 * File này lo bước 1.
 */
final class StageChanges
{
    // Nhận repo cần làm việc.
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Thực hiện add theo một trong 3 cách (ưu tiên từ trên xuống):
     *   - $all = true    : add MỌI thay đổi, kể cả file mới và file đã xoá (`git add -A`).
     *   - $update = true : chỉ add thay đổi của các file git ĐÃ theo dõi, bỏ qua file mới (`git add -u`).
     *   - còn lại        : chỉ add các file có tên trong $paths.
     * Không chọn gì cả thì báo lỗi.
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
