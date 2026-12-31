<?php
/**
 * Làm gì: Nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
 * Dùng đến:
 * - backend/src/Git/History/ReadCommitHistory.php: đọc lịch sử bản lưu Git theo từng trang để giao diện tải thêm dần.
 * - backend/src/Git/Diff/CompareChanges.php: tìm phần khác nhau giữa tệp đang sửa, tệp đã chọn và các bản lưu Git.
 * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
 * - backend/src/Git/Blame/ReadLineAuthors.php: tìm người đã sửa từng dòng của tệp đang xem.
 * - backend/src/Git/History/LogEntry.php: giữ thông tin của một bản lưu trong lịch sử Git.
 * - backend/src/Git/Blame/BlameLine.php: giữ thông tin người sửa và bản lưu tương ứng với một dòng trong tệp.
 * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
 * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
 */


declare(strict_types=1);

namespace App\Http\Git;

use App\Git\Blame\BlameLine;
use App\Git\Blame\ReadLineAuthors;
use App\Git\Diff\CompareChanges;
use App\Git\History\LogEntry;
use App\Git\History\ReadCommitHistory;
use App\Http\EndpointController;
use App\Http\HttpException;

final class HistoryController extends EndpointController
{
    public const ROUTES = [
        '/api/log' => 'log',
        '/api/diff' => 'diff',
        '/api/blame' => 'blame',
    ];

    /**
     * Làm gì: Nhận yêu cầu xem lịch sử bản lưu Git.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng xem lịch sử bản lưu Git.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Git/History/ReadCommitHistory.php: đọc lịch sử bản lưu Git theo từng trang để giao diện tải thêm dần.
     * - backend/src/Git/History/LogEntry.php: giữ thông tin của một bản lưu trong lịch sử Git.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function log(): array
    {
        $this->context->request->requireMethod('GET');
        $entries = (new ReadCommitHistory($this->context->repository()))->run(
            $this->context->request->queryInt('limit', 20),
            $this->context->request->queryInt('skip', 0),
            $this->context->request->query('revision'),
            $this->context->request->query('path'),
        );

        return ['commits' => array_map(static fn (LogEntry $entry): array => $entry->toArray(), $entries)];
    }

    /**
     * Làm gì: Nhận yêu cầu so sánh nội dung thay đổi.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng so sánh nội dung thay đổi.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Git/Diff/CompareChanges.php: tìm phần khác nhau giữa tệp đang sửa, tệp đã chọn và các bản lưu Git.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function diff(): array
    {
        $this->context->request->requireMethod('GET');

        return ['diff' => (new CompareChanges($this->context->repository()))->run(
            $this->context->request->query('mode') ?? 'worktree',
            $this->context->request->query('from'),
            $this->context->request->query('to'),
            $this->context->request->query('path'),
        )->toArray()];
    }

    /**
     * Làm gì: Nhận yêu cầu tìm người sửa từng dòng.
     * Cách làm:
     * 1. Kiểm tra cách gửi yêu cầu và đọc thông tin người dùng cung cấp.
     * 2. Nhờ phần xử lý tương ứng tìm người sửa từng dòng.
     * 3. Đưa kết quả cho phần gửi phản hồi, hoặc báo lỗi khi không làm được.
     * Dùng đến:
     * - backend/src/Http/HttpException.php: giữ nội dung lỗi và mã kết quả để báo lại cho giao diện.
     * - backend/src/Git/Blame/ReadLineAuthors.php: tìm người đã sửa từng dòng của tệp đang xem.
     * - backend/src/Git/Blame/BlameLine.php: giữ thông tin người sửa và bản lưu tương ứng với một dòng trong tệp.
     * - backend/src/Http/ApiContext.php: giữ các phần hỗ trợ dùng chung trong một lần nhận yêu cầu từ giao diện.
     * - backend/src/Http/Request.php: đọc và kiểm tra thông tin mà giao diện gửi lên máy chủ.
     */
    public function blame(): array
    {
        $this->context->request->requireMethod('GET');
        $file = $this->context->request->query('file');
        if ($file === null) {
            throw new HttpException('Thiếu tham số file.');
        }

        $lines = (new ReadLineAuthors($this->context->repository()))->run(
            $file,
            $this->context->request->queryIntOrNull('lineStart'),
            $this->context->request->queryIntOrNull('lineEnd'),
            $this->context->request->query('revision'),
        );

        return ['lines' => array_map(static fn (BlameLine $line): array => $line->toArray(), $lines)];
    }
}
