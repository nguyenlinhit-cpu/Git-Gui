<?php
/**
 * Làm gì: Gửi các bản lưu lên nhánh đích mà không ghi đè lịch sử mới của người khác.
 * Dùng đến:
 * - backend/src/Git/Push/ReadPushPreview.php: so sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/Commit/CreateCommit.php: tạo một bản lưu Git từ những thay đổi người dùng đã chọn.
 */


declare(strict_types=1);

namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;


final class PushCommits
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để gửi các bản lưu lên nhánh đích mà không ghi đè lịch sử mới của người khác.
     */
    public function __construct(private readonly GitRepository $repository) {}

    /**
     * Làm gì: Gửi các bản lưu lên nhánh đã xem trước.
     * Cách làm:
     * 1. Kiểm tra kho, nhánh và các mã bản lưu được chốt ở lần xem trước.
     * 2. Đọc lại phía nhận để phát hiện thay đổi mới hoặc lịch sử đã tách hướng.
     * 3. Chỉ gửi khi còn khớp thông tin đã xác nhận, không tự ghi đè lịch sử của người khác.
     * Dùng đến:
     * - backend/src/Git/Push/ReadPushPreview.php: so sánh nhánh trên máy với nhánh đích trước khi cho phép gửi thay đổi.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/Commit/CreateCommit.php: tạo một bản lưu Git từ những thay đổi người dùng đã chọn.
     */
    public function run(string $url, string $remote, string $branch, string $head, string $target, array $env = [], ?string $message = null): array
    {
        $this->repository->requireCommit($head);
        // Tải lại bản xem trước trực tiếp từ remote ngay trước khi đẩy để chống lệch trạng thái (TOCTOU).
        $preview = (new ReadPushPreview($this->repository))->run($url, $remote, $branch, true, $env);
        if ($preview['head'] !== $head || $preview['target'] !== $target) {
            throw new GitException('Commit hoặc nhánh đích đã thay đổi. Hãy tải lại bản xem trước rồi xác nhận lại.');
        }
        if (!$preview['canPush']) throw new GitException($preview['diverged'] ? 'Nhánh đích có commit mới. Hãy đồng bộ lịch sử trước khi push.' : 'Không có commit mới để push.');
        $amended = false;
        if ($message !== null) {
            GitRepository::assertPath($message, 'Nội dung commit');
            if (trim($message) === '') throw new GitException('Nội dung commit không được để trống.');
            // Đọc lời nhắn đầy đủ (%B) của commit hiện tại để chỉ amend khi người dùng thực sự sửa chữ.
            $previousMessage = trim($this->repository->runOrFail(['show', '-s', '--format=%B', $head])->stdout);
            if (trim($message) !== $previousMessage) {
                // Cờ --only ngăn không cho các thay đổi đang stage bị gộp nhầm khi chỉ muốn sửa lời nhắn commit.
                $commit = (new \App\Git\Commit\CreateCommit($this->repository))->run($message, amend: true, messageOnly: true);
                $head = $commit->hash;
                $amended = true;
            }
        }
        // Đẩy đích danh mã $head tới nhánh đích trên remote; cho phép tối đa 120 giây vì thao tác mạng có thể chậm.
        $result = $this->repository->runner->run(['push', '--porcelain', $url, $head . ':refs/heads/' . $branch], $this->repository->path, 120, $env);
        if (!$result->isSuccess()) throw new GitException('Push thất bại. Kiểm tra quyền ghi, quy tắc bảo vệ nhánh và lịch sử remote.' . ($amended ? ' Commit gần nhất đã được sửa trên máy; hãy tải lại bản xem trước để thử lại.' : ''), $result->exitCode, trim($result->stderr . "\n" . $result->stdout));
        // Cập nhật tham chiếu remote lưu sẵn trên máy để nút Push phản ánh ngay việc gửi đã thành công.
        $updated = $this->repository->run(['update-ref', 'refs/remotes/' . $remote . '/' . $branch, $head]);
        return ['branch' => $branch, 'head' => $head,
            'warning' => $updated->isSuccess() ? null : 'Đã push nhưng không cập nhật được remote ref trên máy. Hãy tải lại bản xem trước.'];
    }
}
