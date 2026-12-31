<?php

declare(strict_types=1);

namespace App\Git\Blame;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Blame" (`git blame`) — truy tìm nguồn gốc từng dòng của
 *   một file để biết dòng đó do ai viết lần cuối, vào thời điểm nào và trong commit nào.
 *   Vì lệnh `git blame` chỉ in ra văn bản thuần khó đọc, class này sẽ tự chạy lệnh
 *   với định dạng máy dễ hiểu (`--line-porcelain`), rồi phân tích thành danh sách
 *   các đối tượng `BlameLine` gọn gàng cho giao diện web hiển thị thành bảng.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/blame`) khi người dùng mở tab Blame.
 *   - Gọi tới: `GitRepository::assertPath()`, `GitRepository::assertRevision()`,
 *     `GitRepository::runOrFail()` (chạy lệnh `git blame --line-porcelain ...`).
 *   - Khởi tạo và trả về danh sách đối tượng `BlameLine`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Kiểm tra an toàn tên file và tên mốc lịch sử (revision) nếu có.
 *   2. Lắp ráp danh sách tham số cho `git blame --line-porcelain` (thêm `-L` nếu chỉ xem một khoảng dòng).
 *   3. Chạy lệnh Git qua `GitRepository::runOrFail()` và lấy toàn bộ văn bản kết quả.
 *   4. Đọc từng dòng văn bản theo cấu trúc khối (mở đầu bằng mã commit -> các dòng thông tin
 *      tác giả -> kết thúc bằng dòng nội dung bắt đầu bởi ký tự TAB) và gom thành mảng `BlameLine`.
 * =============================================================================
 */
final class ReadLineAuthors
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ đọc thông tin tác giả từng dòng (Blame) gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Đối tượng đại diện cho repo đang mở.
     *   - Đầu ra: Đối tượng `ReadLineAuthors` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng cho mọi lệnh `git blame`.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Chạy lệnh `git blame` cho toàn bộ một file (hoặc một khoảng dòng cụ thể, tại một mốc commit tùy chọn)
     *   và trả về danh sách chi tiết tác giả cho từng dòng.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $file      (string): Đường dẫn tương đối của file trong repo cần xem blame.
     *       + $lineStart (int|null): Số dòng bắt đầu xem (null = xem cả file).
     *       + $lineEnd   (int|null): Số dòng kết thúc (null = chỉ xem duy nhất dòng `$lineStart`).
     *       + $revision  (string|null): Nhánh hoặc mã commit muốn xem ngược thời gian (null = trạng thái hiện tại).
     *   - Đầu ra: (list<BlameLine>) Danh sách đối tượng `BlameLine` theo đúng thứ tự dòng.
     *   - Ngoại lệ: Ném `GitException` nếu tên file/revision không hợp lệ hoặc lệnh Git thất bại.
     *
     * Gọi đến đâu:
     *   - Gọi `GitRepository::assertPath()` và `GitRepository::assertRevision()` để kiểm tra đầu vào an toàn.
     *   - Gọi `$this->repository->runOrFail($args)` (chạy `git blame --line-porcelain ...`).
     *   - Gọi `$this->parse()` để chuyển đầu ra dạng chữ sang mảng `BlameLine`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra tên file không rỗng và không chứa ký tự NUL.
     *   - Bước 2: Khởi tạo tham số `['blame', '--line-porcelain']` để Git in đủ thông tin lặp lại cho từng dòng.
     *   - Bước 3: Nếu người dùng chỉ định `$lineStart`, tự động chuẩn hóa số dòng >= 1 và `$end >= $start` rồi thêm `-L start,end`.
     *   - Bước 4: Nếu có `$revision`, kiểm tra hợp lệ và đưa vào tham số.
     *   - Bước 5: Đặt dấu phân tách `'--'` trước `$file` (để tên file dù có dấu `-` cũng không bị nhầm là tùy chọn), chạy lệnh và đưa stdout cho `parse()`.
     *
     * @param string      $file      Tên file cần xem.
     * @param int|null    $lineStart Chỉ xem từ dòng này (null = cả file).
     * @param int|null    $lineEnd   Đến dòng này (null = chỉ một dòng $lineStart).
     * @param string|null $revision  Xem ở thời điểm commit/nhánh nào (null = hiện tại).
     * @return list<BlameLine>
     * @throws GitException
     */
    public function run(
        string $file,
        ?int $lineStart = null,
        ?int $lineEnd = null,
        ?string $revision = null,
    ): array {
        GitRepository::assertPath($file, 'File blame');

        // --line-porcelain: yêu cầu git in đầy đủ thông tin cho TỪNG dòng, theo định dạng cố định dễ đọc bằng máy.
        $args = ['blame', '--line-porcelain'];

        // Có chọn khoảng dòng thì thêm "-L đầu,cuối". Tự sửa số vô lý (vd. dòng 0, hoặc cuối < đầu).
        if ($lineStart !== null) {
            $start = max(1, $lineStart);
            $end = $lineEnd === null ? $start : max($start, $lineEnd);
            $args[] = '-L';
            $args[] = $start . ',' . $end;
        }

        if ($revision !== null) {
            $args[] = GitRepository::assertRevision($revision, 'Revision blame');
        }

        // Dấu '--' báo cho Git biết mọi thứ phía sau chắc chắn là đường dẫn file, không phải cờ lệnh.
        $args[] = '--';
        $args[] = $file;

        return $this->parse($this->repository->runOrFail($args)->stdout);
    }

    /**
     * Chức năng:
     *   Phân tích chuỗi văn bản thô từ `git blame --line-porcelain` thành danh sách đối tượng `BlameLine`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $raw (string) - Toàn bộ nội dung stdout do lệnh `git blame --line-porcelain` in ra.
     *   - Đầu ra: (list<BlameLine>) Danh sách các dòng blame đã trích xuất đầy đủ.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->flush($current, $lines)` mỗi khi hoàn thành một khối dòng.
     *   - Dùng các hàm chuỗi PHP: `explode()`, `preg_match()`, `str_starts_with()`, `substr()`, `trim()`.
     *
     * Cách hoạt động:
     *   Mỗi dòng trong file được Git in ra thành một khối theo mẫu:
     *     `[^]<hash 40 hoặc 64 ký tự> <dòng-gốc> <dòng-cuối> [số-dòng-nhóm]`
     *     `author <tên>` / `author-mail <<email>>` / `author-time <timestamp>` / `summary <tiêu-đề>`
     *     `<TAB><nội dung thật của dòng>`
     *   - Bước 1: Tách `$raw` theo từng dòng xuống dòng `\n` và duyệt tuần tự.
     *   - Bước 2: Nếu khớp dòng mở đầu khối (regex bắt hash 40/64 ký tự + số dòng), chốt khối cũ (nếu có) và khởi tạo mảng `$current` mới.
     *   - Bước 3: Nếu dòng bắt đầu bằng ký tự TAB `"\t"`, bỏ ký tự TAB đầu tiên làm `content` rồi gọi `flush()` để chốt thành `BlameLine`.
     *   - Bước 4: Với các dòng thông tin dạng `khóa giá-trị`, tách tại khoảng trắng đầu tiên và chỉ lưu `author`, `author-mail`, `author-time`, `summary`.
     *   - Bước 5: Sau khi hết vòng lặp, gọi `flush()` thêm lần cuối để không sót dòng cuối cùng.
     */
    private function parse(string $raw): array
    {
        $lines = [];
        $current = null; // khối đang đọc dở (null = chưa có)

        foreach (explode("\n", $raw) as $line) {
            // Dòng mở đầu khối: [^]mã-commit số-dòng-cũ số-dòng-mới [số dòng trong nhóm].
            // Dấu '^' ở đầu = commit giới hạn. Mã dài 40 ký tự (hoặc 64 với kiểu mã SHA-256 mới).
            if (preg_match('/^(\^?)([0-9a-f]{40}|[0-9a-f]{64}) (\d+) (\d+)(?: (\d+))?$/', $line, $match) === 1) {
                $this->flush($current, $lines);
                $current = [
                    'hash' => $match[2],
                    'originalLine' => (int) $match[3],
                    'finalLine' => (int) $match[4],
                    'boundary' => $match[1] === '^',
                    'author' => '',
                    'email' => '',
                    'authorTime' => 0,
                    'summary' => '',
                    'content' => null,
                ];

                continue;
            }

            // Chưa vào khối nào thì bỏ qua dòng này.
            if ($current === null) {
                continue;
            }

            // Dòng bắt đầu bằng TAB = nội dung thật của dòng trong file -> khối đã đủ, chốt lại.
            if (str_starts_with($line, "\t")) {
                $current['content'] = substr($line, 1);
                $this->flush($current, $lines);

                continue;
            }

            // Còn lại là dòng thông tin dạng "tên giá-trị": tách ở dấu cách đầu tiên.
            $parts = explode(' ', $line, 2);
            if (count($parts) !== 2) {
                continue;
            }

            // Chỉ lấy những thông tin cần dùng; các thông tin khác (committer, filename, ...) bỏ qua.
            [$key, $value] = $parts;
            switch ($key) {
                case 'author':
                    $current['author'] = $value;
                    break;
                case 'author-mail':
                    $current['email'] = trim($value, '<>');
                    break;
                case 'author-time':
                    $current['authorTime'] = (int) $value;
                    break;
                case 'summary':
                    $current['summary'] = $value;
                    break;
            }
        }

        // Dòng cuối cùng có thể chưa flush nếu output không kết thúc bằng newline.
        $this->flush($current, $lines);

        return $lines;
    }

    /**
     * Chức năng:
     *   "Chốt sổ" khối dữ liệu blame đang đọc dở: chuyển mảng tạm `$current` thành đối tượng `BlameLine`,
     *   đưa vào danh sách kết quả `$lines` rồi đặt lại `$current = null` để sẵn sàng cho khối kế tiếp.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào (truyền tham chiếu `&`, tức là sửa trực tiếp biến của nơi gọi):
     *       + $current (array|null): Khối thông tin đang gom cho dòng hiện tại.
     *       + $lines   (list<BlameLine>): Danh sách kết quả đang tích lũy.
     *   - Đầu ra: Không trả về giá trị (void); cập nhật trực tiếp `$lines` và đặt `$current = null`.
     *
     * Gọi đến đâu:
     *   - Khởi tạo đối tượng `new BlameLine(...)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu chưa có khối (`$current === null`) hoặc khối chưa có nội dung dòng (`content === null`) thì thoát sớm không làm gì.
     *   - Bước 2: Tạo `BlameLine` mới từ các trường trong `$current`, thêm vào cuối `$lines` và xóa trắng `$current`.
     *
     * @param array{hash: string, originalLine: int, finalLine: int, boundary: bool, author: string, email: string, authorTime: int, summary: string, content: string|null}|null $current
     * @param list<BlameLine> $lines
     */
    private function flush(?array &$current, array &$lines): void
    {
        if ($current === null || $current['content'] === null) {
            return;
        }

        $lines[] = new BlameLine(
            $current['hash'],
            $current['originalLine'],
            $current['finalLine'],
            $current['author'],
            $current['email'],
            $current['authorTime'],
            $current['summary'],
            $current['content'],
            $current['boundary'],
        );
        $current = null;
    }
}
