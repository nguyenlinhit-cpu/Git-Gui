<?php
/**
 * Làm gì: Đọc lịch sử bản lưu Git theo từng trang để giao diện tải thêm dần.
 * Dùng đến:
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/History/LogEntry.php: giữ thông tin của một bản lưu trong lịch sử Git.
 */


declare(strict_types=1);

namespace App\Git\History;

use App\Git\GitException;
use App\Git\GitRepository;


final class ReadCommitHistory
{
    // "Mẫu" yêu cầu git in mỗi commit theo thứ tự: mã đầy đủ, mã rút gọn, tên, email, ngày, tiêu đề, nội dung.
    //   %x1F = ký tự vô hình dùng để NGĂN CÁCH các thông tin trong một commit.
    //   %x1E = ký tự vô hình dùng để NGĂN CÁCH các commit với nhau.
    // Dùng ký tự vô hình (thay vì dấu phẩy hay xuống dòng) vì lời ghi chú của commit
    // có thể chứa bất kỳ chữ nào, kể cả xuống dòng — nhưng gần như không bao giờ chứa ký tự này.
    private const FORMAT = '%H%x1F%h%x1F%an%x1F%ae%x1F%aI%x1F%s%x1F%b%x1E';

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc lịch sử bản lưu Git theo từng trang để giao diện tải thêm dần.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Đọc thêm một trang lịch sử bản lưu Git.
     * Cách làm:
     * 1. Kiểm tra số lượng cần đọc và số mục đã bỏ.
     * 2. Nhờ Git đọc các thông tin bản lưu, người tạo, ngày và nội dung.
     * 3. Tách kết quả thành từng bản lưu để giao diện dùng tiếp.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/History/LogEntry.php: giữ thông tin của một bản lưu trong lịch sử Git.
     *
     * @param int         $limit    Lấy tối đa bao nhiêu commit (tự giới hạn trong khoảng 1..1000).
     * @param int         $skip     Bỏ qua bao nhiêu commit đầu (để lấy trang tiếp theo).
     * @param string|null $revision Xem lịch sử từ nhánh/commit nào (null = vị trí hiện tại).
     * @param string|null $path     Chỉ lấy các commit có đụng tới file/thư mục này (null = tất cả).
     * @return list<LogEntry>
     * @throws GitException
     */
    public function run(
        int $limit = 20,
        int $skip = 0,
        ?string $revision = null,
        ?string $path = null,
    ): array {
        $limit = max(1, min($limit, 1000));
        $skip = max(0, $skip);

        $args = [
            'log',
            '--no-color',
            '--pretty=format:' . self::FORMAT,
            '-n',
            (string) $limit,
            '--skip=' . $skip,
        ];

        if ($revision !== null) {
            $args[] = GitRepository::assertRevision($revision, 'Revision log');
        }

        if ($path !== null) {
            $args[] = '--';
            $args[] = GitRepository::assertPath($path, 'Path log');
        }

        // Repo mới chưa có commit: git log báo lỗi, nhưng với người dùng đây chỉ là lịch sử rỗng.
        if ($revision === null && !$this->repository->run(['rev-parse', '--verify', '-q', 'HEAD'])->isSuccess()) {
            return [];
        }

        // Chạy lệnh, rồi cắt kết quả: trước hết thành từng commit, sau đó mỗi commit thành 7 thông tin.
        $raw = $this->repository->runOrFail($args)->stdout;
        $entries = [];

        foreach (explode("\x1E", $raw) as $record) {
            $record = ltrim($record, "\r\n");
            if ($record === '') {
                continue;
            }

            // Cắt tối đa 7 phần; thiếu phần nào (dữ liệu hỏng) thì bỏ qua commit này.
            $fields = explode("\x1F", $record, 7);
            if (count($fields) < 7) {
                continue;
            }

            $entries[] = new LogEntry(
                $fields[0],
                $fields[1],
                $fields[2],
                $fields[3],
                $fields[4],
                $fields[5],
                rtrim($fields[6], "\r\n"),
            );
        }

        return $entries;
    }
}
