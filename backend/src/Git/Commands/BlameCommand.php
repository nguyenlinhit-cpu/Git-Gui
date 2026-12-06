<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\Dto\BlameLine;
use App\Git\GitException;
use App\Git\GitRepository;

/*
 * CHỨC NĂNG "BLAME" (`git blame`): xem từng dòng của một file do ai viết, lúc nào, trong commit nào.
 *
 * Git in kết quả ra dưới dạng văn bản; file này đọc văn bản đó và chuyển thành
 * danh sách BlameLine (mỗi dòng của file = một BlameLine) cho trang web hiển thị thành bảng.
 */
final class BlameCommand
{
    // Nhận repo cần làm việc.
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chạy blame cho một file.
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

        $args[] = '--';
        $args[] = $file;

        return $this->parse($this->repository->runOrFail($args)->stdout);
    }

    /**
     * Đọc văn bản git blame in ra và chuyển thành danh sách BlameLine.
     *
     * Với mỗi dòng của file, git in ra một "khối" như sau:
     *   a1b2c3...(40 ký tự) 12 15        <- mã commit, số dòng lúc đó, số dòng hiện tại
     *   author Nguyen Van A              <- các dòng "tên-thông-tin giá-trị"
     *   author-mail <a@example.com>
     *   author-time 1700000000
     *   summary Sửa lỗi đăng nhập
     *   ...
     *   <TAB>nội dung thật của dòng      <- dòng bắt đầu bằng ký tự TAB = kết thúc khối
     *
     * Cách đọc: đi qua từng dòng; gặp dòng mã commit thì mở khối mới, gặp các dòng thông tin
     * thì ghi vào khối, gặp dòng TAB thì ghi nội dung và "chốt" khối thành một BlameLine.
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
     * "Chốt" khối đang đọc: nếu khối đã có nội dung dòng thì tạo BlameLine, thêm vào danh sách
     * kết quả, rồi xoá khối để chuẩn bị đọc khối tiếp theo. Khối chưa đủ thì không làm gì.
     * (Dấu & = hàm được phép sửa trực tiếp biến của nơi gọi.)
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
