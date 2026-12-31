<?php

declare(strict_types=1);

namespace App\Git\Commit;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\Identity\ConfigureGitIdentity;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Thực hiện chức năng "Commit" (`git commit`) — lưu các thay đổi đã được chọn
 *   (stage/add) thành một mốc chính thức trong lịch sử Git. Giống như nhấn nút
 *   "Lưu phiên bản" kèm lời ghi chú giải thích bạn vừa làm gì, giúp sau này có
 *   thể tra cứu, so sánh hoặc khôi phục lại bất kỳ lúc nào.
 *   Hỗ trợ cả tạo commit mới, sửa lại commit gần nhất (`--amend`), chỉ đổi lời
 *   nhắn commit (`--amend --only`), commit rỗng (`--allow-empty`) và tự động stage (`-a`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/commit`) khi người dùng bấm nút Commit.
 *   - Gọi tới:
 *       + `GitRepository::assertPath()` để kiểm tra an toàn lời nhắn commit.
 *       + `ConfigureGitIdentity::assertConfigured()` để đảm bảo đã khai báo tên và email Git.
 *       + `GitRepository::run()` (chạy `git commit ...`) và `GitRepository::runOrFail()`
 *         (chạy `git rev-parse HEAD` và `git rev-parse --short HEAD` để lấy mã commit mới).
 *   - Khởi tạo và trả về `CommitResult`; ném `GitException` khi có lỗi.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Kiểm tra lời ghi chú commit không rỗng và không chứa ký tự lạ NUL.
 *   2. Xác minh người dùng đã cấu hình `user.name` và `user.email` trong Git.
 *   3. Lắp ráp lệnh `git commit -m <message>` cùng các cờ tùy chọn (`--only`, `--amend`,
 *      `--allow-empty`, `-a`).
 *   4. Chạy lệnh: nếu lỗi thì phân tích thông báo (ví dụ "nothing to commit") để trả câu lỗi
 *      tiếng Việt dễ hiểu; nếu thành công thì đọc mã hash đầy đủ + rút gọn của HEAD và trả về `CommitResult`.
 * =============================================================================
 */
final class CreateCommit
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ tạo commit gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Đối tượng đại diện cho repo đang thao tác.
     *   - Đầu ra: Đối tượng `CreateCommit` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng khi thực thi `git commit`.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Tạo một commit mới (hoặc sửa lại commit gần nhất theo các tùy chọn bật kèm)
     *   và trả về mã hash cùng thông báo kết quả của commit đó.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $message     (string): Lời ghi chú mô tả thay đổi của commit (bắt buộc không rỗng).
     *       + $amend       (bool): `true` = ghi đè/chỉnh sửa commit gần nhất thay vì tạo commit mới.
     *       + $allowEmpty  (bool): `true` = cho phép tạo commit dù không có file nào thay đổi.
     *       + $all         (bool): `true` = tự động stage mọi file đã theo dõi bị sửa/xóa (`-a`) trước khi commit.
     *       + $messageOnly (bool): `true` = chỉ sửa lời ghi chú của commit gần nhất (`--only`), giữ nguyên các file đang stage.
     *   - Đầu ra: (CommitResult) Chứa mã hash đầy đủ, mã rút gọn và stdout từ Git.
     *   - Ngoại lệ: Ném `GitException` nếu message trống, chưa khai báo danh tính Git, dùng sai cờ, hoặc không có gì để commit.
     *
     * Gọi đến đâu:
     *   - Gọi `GitRepository::assertPath()`.
     *   - Tạo `new ConfigureGitIdentity($this->repository->runner)` và gọi `assertConfigured($this->repository->path)`.
     *   - Gọi `$this->repository->run($args)` để chạy `git commit ...`.
     *   - Gọi `$this->repository->runOrFail(['rev-parse', 'HEAD'])` và `['rev-parse', '--short', 'HEAD']`.
     *   - Tạo và trả về `new CommitResult(...)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra `$message` hợp lệ (không NUL, không chỉ toàn khoảng trắng).
     *   - Bước 2: Gọi `ConfigureGitIdentity::assertConfigured()` đảm bảo Git đã biết tên & email tác giả.
     *   - Bước 3: Ghép các cờ lệnh; nếu bật `$messageOnly` mà không bật `$amend` thì báo lỗi ngay.
     *   - Bước 4: Chạy `git commit`. Nếu thất bại, kiểm tra stdout bằng regex để nhận diện trường hợp
     *     "không có thay đổi nào được stage" và ném `GitException` tiếng Việt thân thiện.
     *   - Bước 5: Khi thành công, dùng `git rev-parse` đọc mã hash đầy đủ và rút gọn của `HEAD` (commit vừa tạo) rồi trả về `CommitResult`.
     *
     * @param string $message    Lời ghi chú cho commit.
     * @param bool   $amend      true = sửa lại commit gần nhất thay vì tạo commit mới.
     * @param bool   $allowEmpty true = cho phép commit dù không có thay đổi nào.
     * @param bool   $all        true = tự add mọi file đã theo dõi có thay đổi rồi commit luôn.
     * @param bool   $messageOnly true = amend nội dung, giữ nguyên cây tệp và các thay đổi đang stage.
     * @throws GitException
     */
    public function run(
        string $message,
        bool $amend = false,
        bool $allowEmpty = false,
        bool $all = false,
        bool $messageOnly = false,
    ): CommitResult {
        GitRepository::assertPath($message, 'Message commit');

        if (trim($message) === '') {
            throw new GitException('Message commit không được để trống.');
        }

        // Bắt buộc có user.name và user.email (local hoặc --global) trước khi commit.
        (new ConfigureGitIdentity($this->repository->runner))->assertConfigured($this->repository->path);

        $args = ['commit', '-m', $message];
        if ($messageOnly) {
            // Cờ --only chỉ có ý nghĩa khi đi kèm --amend để chỉ sửa lời nhắn mà không động tới file đang stage.
            if (!$amend) throw new GitException('Chỉ sửa nội dung cần dùng với amend.');
            $args[] = '--only';
        }
        if ($amend) {
            $args[] = '--amend';
        }
        if ($allowEmpty) {
            $args[] = '--allow-empty';
        }
        if ($all) {
            $args[] = '-a';
        }

        $result = $this->repository->run($args);
        if (!$result->isSuccess()) {
            // "nothing to commit" được git in ra stdout chứ không phải stderr.
            $detail = trim($result->stderr) !== '' ? $result->stderr : $result->stdout;
            // Các dạng: "nothing to commit", "nothing added to commit", "no changes added to commit".
            $message = preg_match('/nothing (added )?to commit|no changes added to commit/', $result->stdout) === 1
                ? 'Không có gì để commit. Hãy add file trước.'
                : 'Commit thất bại.';
            throw new GitException($message, $result->exitCode, $detail);
        }
        // HEAD = "commit mới nhất ở vị trí hiện tại", chính là commit vừa tạo. rev-parse đổi nó thành mã.
        $hash = trim($this->repository->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $shortHash = trim($this->repository->runOrFail(['rev-parse', '--short', 'HEAD'])->stdout);

        return new CommitResult($hash, $shortHash, trim($result->stdout));
    }
}
