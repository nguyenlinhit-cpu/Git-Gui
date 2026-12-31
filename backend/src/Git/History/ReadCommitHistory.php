<?php

declare(strict_types=1);

namespace App\Git\History;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Log" (`git log`) — đọc cuốn sổ nhật ký lịch sử các commit
 *   trong repo theo thứ tự mới nhất lên trước. Hỗ trợ phân trang (`limit`, `skip`),
 *   lọc theo một nhánh/commit cụ thể (`revision`) và lọc chỉ các commit có chạm tới
 *   một file hoặc thư mục nhất định (`path`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/log`) khi người dùng mở tab Lịch sử
 *     hoặc nhấn "Tải thêm" commit cũ hơn.
 *   - Gọi tới: `GitRepository::assertRevision()`, `GitRepository::assertPath()`,
 *     `GitRepository::run()` (kiểm tra `git rev-parse --verify -q HEAD` cho repo rỗng)
 *     và `GitRepository::runOrFail()` (chạy `git log --pretty=format:...`).
 *   - Tạo và trả về danh sách các đối tượng `LogEntry`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Chuẩn hóa giới hạn phân trang (`limit` trong 1..1000, `skip >= 0`).
 *   2. Lắp ráp lệnh `git log` dùng mẫu định dạng đặc biệt chứa ký tự điều khiển vô hình
 *      `%x1F` (ngăn cách từng trường) và `%x1E` (ngăn cách từng commit) để không bao giờ
 *      bị vỡ bố cục dù lời nhắn commit có chứa dấu phẩy hay xuống dòng.
 *   3. Nếu repo mới khởi tạo chưa có commit nào (HEAD chưa tồn tại), trả về mảng rỗng `[]`
 *      thay vì báo lỗi.
 *   4. Chạy lệnh, tách chuỗi theo `\x1E` rồi `\x1F` và dựng thành mảng `LogEntry`.
 * =============================================================================
 */
final class ReadCommitHistory
{
    // "Mẫu" yêu cầu git in mỗi commit theo thứ tự: mã đầy đủ, mã rút gọn, tên, email, ngày, tiêu đề, nội dung.
    //   %x1F = ký tự vô hình dùng để NGĂN CÁCH các thông tin trong một commit.
    //   %x1E = ký tự vô hình dùng để NGĂN CÁCH các commit với nhau.
    // Dùng ký tự vô hình (thay vì dấu phẩy hay xuống dòng) vì lời ghi chú của commit
    // có thể chứa bất kỳ chữ nào, kể cả xuống dòng — nhưng gần như không bao giờ chứa ký tự này.
    private const FORMAT = '%H%x1F%h%x1F%an%x1F%ae%x1F%aI%x1F%s%x1F%b%x1E';

    /**
     * Chức năng:
     *   Khởi tạo dịch vụ đọc lịch sử commit gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang mở.
     *   - Đầu ra: Đối tượng `ReadCommitHistory` sẵn sàng gọi `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng cho mọi lệnh `git log`.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Đọc một trang danh sách lịch sử commit của repo, hỗ trợ phân trang và bộ lọc nhánh/file.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $limit    (int): Số commit tối đa muốn lấy (tự động kẹp trong khoảng `1..1000`, mặc định `20`).
     *       + $skip     (int): Số commit đầu tiên cần bỏ qua để phân trang (tự động kẹp `>= 0`, mặc định `0`).
     *       + $revision (string|null): Nhánh hoặc commit làm điểm xuất phát (null = nhánh hiện tại `HEAD`).
     *       + $path     (string|null): Đường dẫn file/thư mục để lọc lịch sử riêng cho đối tượng đó (null = toàn repo).
     *   - Đầu ra: (list<LogEntry>) Mảng các đối tượng `LogEntry` từ mới nhất tới cũ hơn (rỗng nếu repo chưa có commit).
     *   - Ngoại lệ: Ném `GitException` nếu revision/path không hợp lệ hoặc lệnh `git log` gặp lỗi.
     *
     * Gọi đến đâu:
     *   - Gọi `GitRepository::assertRevision()` và `GitRepository::assertPath()`.
     *   - Gọi `$this->repository->run(['rev-parse', '--verify', '-q', 'HEAD'])` để kiểm tra repo chưa có commit.
     *   - Gọi `$this->repository->runOrFail($args)` (chạy `git log --no-color --pretty=format:...`).
     *   - Khởi tạo `new LogEntry(...)` cho từng bản ghi đọc được.
     *
     * Cách hoạt động:
     *   - Bước 1: Giới hạn `$limit` trong [1, 1000] và `$skip >= 0` để tránh yêu cầu quá tải.
     *   - Bước 2: Xây dựng mảng tham số cho `git log` với định dạng phân cách `self::FORMAT`, thêm `$revision` và `$path` (sau dấu `--`) nếu có.
     *   - Bước 3: Nếu không truyền `$revision` và kiểm tra `HEAD` chưa tồn tại (repo mới tạo tinh), trả ngay `[]`.
     *   - Bước 4: Chạy `git log`, tách từng bản ghi theo ký tự `\x1E`, cắt từng bản ghi thành 7 phần theo `\x1F` và tạo danh sách `LogEntry`.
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
