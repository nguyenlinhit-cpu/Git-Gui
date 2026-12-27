<?php

declare(strict_types=1);

namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;

final class PushCommits
{
    public function __construct(private readonly GitRepository $repository) {}

    public function run(string $url, string $remote, string $branch, string $head, string $target, array $env = []): array
    {
        $this->repository->requireCommit($head);
        $preview = (new ReadPushPreview($this->repository))->run($url, $remote, $branch, true, $env);
        if ($preview['head'] !== $head || $preview['target'] !== $target) {
            throw new GitException('Commit hoặc nhánh đích đã thay đổi. Hãy tải lại bản xem trước rồi xác nhận lại.');
        }
        if (!$preview['canPush']) throw new GitException($preview['diverged'] ? 'Nhánh đích có commit mới. Hãy đồng bộ lịch sử trước khi push.' : 'Không có commit mới để push.');
        $result = $this->repository->runner->run(['push', '--porcelain', $url, $head . ':refs/heads/' . $branch], $this->repository->path, 120, $env);
        if (!$result->isSuccess()) throw new GitException('Push thất bại. Kiểm tra quyền ghi, quy tắc bảo vệ nhánh và lịch sử remote.', $result->exitCode, $result->stderr);
        // Keep the local remote reference current so the Push button reflects the successful send.
        $updated = $this->repository->run(['update-ref', 'refs/remotes/' . $remote . '/' . $branch, $head]);
        return ['branch' => $branch, 'head' => $head,
            'warning' => $updated->isSuccess() ? null : 'Đã push nhưng không cập nhật được remote ref trên máy. Hãy tải lại bản xem trước.'];
    }
}
