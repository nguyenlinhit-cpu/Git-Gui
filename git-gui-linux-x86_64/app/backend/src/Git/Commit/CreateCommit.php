<?php

declare(strict_types=1);

namespace App\Git\Commit;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\Identity\ConfigureGitIdentity;

/*
 * CHỨC NĂNG "COMMIT" (`git commit`): lưu các thay đổi đã add thành một mốc trong lịch sử.
 *
 * Mỗi commit giống một lần "chụp ảnh" dự án kèm lời ghi chú (message), có tên và email người tạo.
 * Sau này có thể xem lại, so sánh, hoặc quay về bất kỳ mốc nào.
 */
final class CreateCommit
{
    // Nhận repo cần làm việc.
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Tạo commit.
     *
     * Các bước:
     *   1. Kiểm tra lời ghi chú không được để trống.
     *   2. Kiểm tra đã khai báo tên + email chưa (git bắt buộc, để biết ai tạo commit).
     *   3. Chạy `git commit -m "lời ghi chú"` kèm các tùy chọn được bật.
     *   4. Thất bại: đổi lỗi của git thành câu dễ hiểu (vd. "Không có gì để commit").
     *   5. Thành công: hỏi git mã của commit vừa tạo (đầy đủ và rút gọn) rồi trả về.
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
