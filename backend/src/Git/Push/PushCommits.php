<?php

declare(strict_types=1);

namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Push toàn bộ commit mới" (`git push`) từ máy người dùng
 *   lên kho lưu trữ từ xa (remote, chẳng hạn GitHub).
 *   Để tránh đẩy nhầm khi nhánh trên mạng vừa có người khác cập nhật, file này
 *   luôn kiểm tra lại bản xem trước (`ReadPushPreview`) ngay sát lúc push để chắc
 *   chắn commit cục bộ (`$head`) và commit đích (`$target`) vẫn khớp đúng những gì
 *   người dùng đã xem và xác nhận. Ngoài ra còn hỗ trợ chỉnh sửa nhanh lời nhắn của
 *   commit gần nhất (chỉ sửa chữ, không lẫn các file đang stage) ngay trước khi push.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/push`) khi người dùng bấm xác nhận
 *     Push commit trên hộp thoại xem trước.
 *   - Gọi tới:
 *       + `GitRepository::requireCommit()` và `GitRepository::assertPath()`.
 *       + `ReadPushPreview::run()` để kiểm tra lại trạng thái mới nhất của remote.
 *       + `CreateCommit::run()` (với `amend: true, messageOnly: true`) nếu người dùng
 *         sửa lời nhắn của commit đầu nhánh trước khi đẩy.
 *       + `GitRunner::run()` để chạy `git push --porcelain` (có thể kèm `$env` chứa token
 *         xác thực GitHub) và `GitRepository::run()` để chạy `git update-ref`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Xác minh `$head` là mã hash đầy đủ của một commit hợp lệ.
 *   2. Gọi `ReadPushPreview` lấy trạng thái thực tế từ remote; nếu `head` hoặc `target`
 *      đã bị thay đổi so với lúc xem trước hoặc nhánh đã phân kỳ (diverged) thì dừng và báo lỗi.
 *   3. Nếu người dùng sửa lại `$message` khác với lời nhắn cũ của `$head`, gọi `CreateCommit`
 *      chỉ sửa nội dung lời nhắn (`--amend --only`) rồi cập nhật `$head` sang mã commit mới.
 *   4. Chạy `git push --porcelain <url> <head>:refs/heads/<branch>` với thời gian chờ 120 giây.
 *   5. Cập nhật tham chiếu cục bộ `refs/remotes/<remote>/<branch>` để giao diện phản ánh
 *      ngay trạng thái đã đồng bộ (nếu bước cập nhật này lỗi thì trả kèm cảnh báo nhẹ).
 * =============================================================================
 */
final class PushCommits
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ đẩy commit (Push) gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang thao tác.
     *   - Đầu ra: Đối tượng `PushCommits` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để thực thi chuỗi kiểm tra và lệnh `git push`.
     */
    public function __construct(private readonly GitRepository $repository) {}

    /**
     * Chức năng:
     *   Kiểm tra an toàn bản xem trước, tùy chọn sửa lời nhắn commit mới nhất, rồi đẩy
     *   commit `$head` lên nhánh `$branch` của kho từ xa `$url`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $url     (string): Địa chỉ URL của remote đích (vd. `https://github.com/user/repo.git`).
     *       + $remote  (string): Tên remote trong Git (thường là `'origin'`).
     *       + $branch  (string): Tên nhánh đích trên remote (vd. `'main'`).
     *       + $head    (string): Mã hash đầy đủ của commit cục bộ mà người dùng đã xem trước.
     *       + $target  (string): Mã hash hiện tại của nhánh đích trên remote (rỗng `''` nếu nhánh mới chưa tồn tại).
     *       + $env     (array<string, string>): Biến môi trường bổ sung (thường chứa thông tin xác thực HTTPS/token).
     *       + $message (string|null): Lời nhắn commit mới nếu người dùng muốn chỉnh sửa lại commit cuối trước khi push.
     *   - Đầu ra: (array) Gồm `'branch'`, `'head'` (mã commit đã đẩy), và `'warning'` (null hoặc câu cảnh báo nếu không cập nhật được remote ref cục bộ).
     *   - Ngoại lệ: Ném `GitException` nếu trạng thái đã đổi, nhánh bị phân kỳ, không có gì để push hoặc lệnh push bị từ chối.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->repository->requireCommit($head)` và `GitRepository::assertPath()`.
     *   - Gọi `(new ReadPushPreview($this->repository))->run($url, $remote, $branch, true, $env)`.
     *   - Gọi `$this->repository->runOrFail(['show', '-s', '--format=%B', $head])` để đọc lời nhắn cũ.
     *   - Gọi `(new \App\Git\Commit\CreateCommit($this->repository))->run($message, amend: true, messageOnly: true)`.
     *   - Gọi `$this->repository->runner->run(['push', '--porcelain', $url, ...], ..., 120, $env)`.
     *   - Gọi `$this->repository->run(['update-ref', 'refs/remotes/' . $remote . '/' . $branch, $head])`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `$head` đúng là commit hợp lệ và gọi `ReadPushPreview` (chế độ làm mới trực tiếp `fetch = true`)
     *     để đảm bảo cả `$head` cục bộ lẫn `$target` trên remote đều chưa bị thay đổi giữa chừng.
     *   - Bước 2: Kiểm tra `$preview['canPush']`; nếu không thể push thì báo rõ do nhánh đích đã có commit mới (`diverged`) hay không có commit mới.
     *   - Bước 3: Nếu truyền `$message` và nội dung sau khi trim khác lời nhắn hiện tại của `$head`, gọi `CreateCommit` sửa riêng lời nhắn (`--amend --only`) và lấy mã `$head` mới.
     *   - Bước 4: Chạy lệnh `git push --porcelain` đẩy trực tiếp `$head` lên `refs/heads/$branch` (giới hạn 120 giây). Nếu thất bại, thông báo rõ cả trường hợp commit đã lỡ amend trên máy.
     *   - Bước 5: Chạy `git update-ref` cập nhật mốc `refs/remotes/<remote>/<branch>` tại máy để trạng thái nút Push cập nhật ngay lập tức, rồi trả kết quả.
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
