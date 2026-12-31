<?php
/**
 * Làm gì: Tìm người đã sửa từng dòng của tệp đang xem.
 * Dùng đến:
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/Blame/BlameLine.php: giữ thông tin người sửa và bản lưu tương ứng với một dòng trong tệp.
 */


declare(strict_types=1);

namespace App\Git\Blame;

use App\Git\GitException;
use App\Git\GitRepository;


final class ReadLineAuthors
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tìm người đã sửa từng dòng của tệp đang xem.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Tìm người đã sửa từng dòng của tệp đang xem.
     * Cách làm:
     * 1. Kiểm tra tên tệp không rỗng và không chứa ký tự NUL.
     * 2. Chuẩn bị thông tin đưa vào ['blame', '--line-porcelain'] để Git in đủ thông tin lặp lại cho từng dòng.
     * 3. Nếu người dùng chỉ định thông tin cần dùng, tự động thống nhất cách viết số dòng >= 1 và end >= start rồi thêm -L start,end.
     * 4. Đặt dấu phân tách '--' trước tệp (để tên tệp dù có dấu - cũng không bị nhầm là tùy chọn), chạy lệnh và đưa nội dung kết quả cho.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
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
     * Làm gì: Ghép kết quả Git với người đã sửa từng dòng.
     * Cách làm:
     * 1. Đọc lần lượt thông tin bản lưu và người sửa do Git cung cấp.
     * 2. Khi đến một dòng nội dung, ghép dòng đó với thông tin đã đọc.
     * 3. Giữ thứ tự dòng để giao diện đánh dấu đúng vị trí.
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
     * Làm gì: Ghi thêm một nhóm dòng cùng thông tin người sửa vào kết quả.
     * Cách làm:
     * 1. Lấy thông tin đã đọc cho nhóm dòng hiện tại.
     * 2. Thêm kết quả vào danh sách và chuẩn bị đọc nhóm tiếp theo.
     * Dùng đến:
     * - backend/src/Git/Blame/BlameLine.php: giữ thông tin người sửa và bản lưu tương ứng với một dòng trong tệp.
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
