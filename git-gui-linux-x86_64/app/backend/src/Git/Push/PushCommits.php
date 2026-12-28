<?php

declare(strict_types=1);

namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;

final class PushCommits
{
    public function __construct(private readonly GitRepository $repository) {}

    public function run(string $url, string $remote, string $branch, string $head, string $target, array $env = [], ?string $message = null): array
    {
        $this->repository->requireCommit($head);
        $preview = (new ReadPushPreview($this->repository))->run($url, $remote, $branch, true, $env);
        if ($preview['head'] !== $head || $preview['target'] !== $target) {
            throw new GitException('Commit hoặc nhánh đích đã thay đổi. Hãy tải lại bản xem trước rồi xác nhận lại.');
        }
        if (!$preview['canPush']) throw new GitException($preview['diverged'] ? 'Nhánh đích có commit mới. Hãy đồng bộ lịch sử trước khi push.' : 'Không có commit mới để push.');
        $amended = false;
        if ($message !== null) {
            GitRepository::assertPath($message, 'Nội dung commit');
            if (trim($message) === '') throw new GitException('Nội dung commit không được để trống.');
            $previousMessage = trim($this->repository->runOrFail(['show', '-s', '--format=%B', $head])->stdout);
            if (trim($message) !== $previousMessage) {
                // --only prevents staged changes from being included while editing the message.
                $commit = (new \App\Git\Commit\CreateCommit($this->repository))->run($message, amend: true, messageOnly: true);
                $head = $commit->hash;
                $amended = true;
            }
        }
        $result = $this->repository->runner->run(['push', '--porcelain', $url, $head . ':refs/heads/' . $branch], $this->repository->path, 120, $env);
        if (!$result->isSuccess()) throw new GitException('Push thất bại. Kiểm tra quyền ghi, quy tắc bảo vệ nhánh và lịch sử remote.' . ($amended ? ' Commit gần nhất đã được sửa trên máy; hãy tải lại bản xem trước để thử lại.' : ''), $result->exitCode, trim($result->stderr . "\n" . $result->stdout));
        // Keep the local remote reference current so the Push button reflects the successful send.
        $updated = $this->repository->run(['update-ref', 'refs/remotes/' . $remote . '/' . $branch, $head]);
        return ['branch' => $branch, 'head' => $head,
            'warning' => $updated->isSuccess() ? null : 'Đã push nhưng không cập nhật được remote ref trên máy. Hãy tải lại bản xem trước.'];
    }
}
