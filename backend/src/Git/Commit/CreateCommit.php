<?php
/**
 * Làm gì: Tạo một bản lưu Git từ những thay đổi người dùng đã chọn.
 * Dùng đến:
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
 * - backend/src/Git/Commit/CommitResult.php: giữ mã nhận diện và kết quả của bản lưu vừa tạo.
 */


declare(strict_types=1);

namespace App\Git\Commit;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\Identity\ConfigureGitIdentity;


final class CreateCommit
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để tạo một bản lưu Git từ những thay đổi người dùng đã chọn.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Làm gì: Tạo một bản lưu Git từ những thay đổi người dùng đã chọn.
     * Cách làm:
     * 1. Kiểm tra message hợp lệ (không NUL, không chỉ toàn khoảng trắng).
     * 2. Gọi đảm bảo Git đã biết tên & email tác giả.
     * 3. Ghép các cờ lệnh; nếu bật thông tin cần dùng mà không bật amend thì báo lỗi ngay.
     * 4. Khi thành công, dùng git rev-đọc và tách thông tin đọc mã nhận diện đầy đủ và rút gọn của HEAD (bản lưu vừa tạo) rồi đưa ra kết quả phần hỗ trợ tương ứng.
     * Dùng đến:
     * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/Identity/ConfigureGitIdentity.php: đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
     * - backend/src/Git/Commit/CommitResult.php: giữ mã nhận diện và kết quả của bản lưu vừa tạo.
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
