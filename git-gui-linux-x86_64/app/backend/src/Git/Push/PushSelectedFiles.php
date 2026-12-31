<?php

declare(strict_types=1);
namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;
use App\Git\Identity\ConfigureGitIdentity;

final class PushSelectedFiles
{
    public function __construct(private readonly GitRepository $repository) {}

    public function run(string $url, string $remote, string $branch, string $head, string $target, array $files, string $message, array $env = []): array
    {
        $repo = $this->repository;
        $repo->requireCommit($head);
        GitRepository::assertPath($message, 'Nội dung commit');
        if (trim($message) === '') throw new GitException('Nội dung commit không được để trống.');
        $preview = (new ReadPushPreview($repo))->run($url, $remote, $branch, true, $env, true);
        if ($preview['head'] !== $head || $preview['target'] !== $target) throw new GitException('Repo hoặc nhánh đích đã thay đổi. Hãy tải lại bản xem trước.');
        $files = array_values(array_unique($files));
        if (!$files || array_diff($files, $preview['files'])) throw new GitException('Chọn ít nhất một tệp hợp lệ trong bản xem trước.');
        if (array_intersect($files, $preview['conflicts'])) throw new GitException('Tệp được chọn đã thay đổi trên remote. Hãy đồng bộ các tệp này trước khi gửi.');
        (new ConfigureGitIdentity($repo->runner))->assertConfigured($repo->path);
        $index = tempnam(sys_get_temp_dir(), 'git-gui-push-');
        if ($index === false) throw new GitException('Không tạo được index tạm để chọn tệp.');
        if (!unlink($index)) throw new GitException('Không khởi tạo được index tạm.');
        $indexEnv = ['GIT_INDEX_FILE' => $index];
        $run = function (array $args) use ($repo, $indexEnv) {
            $result = $repo->runner->run($args, $repo->path, null, $indexEnv);
            if (!$result->isSuccess()) throw new GitException('Không tạo được commit từ các tệp đã chọn.', $result->exitCode, $result->stderr);
            return $result;
        };
        try {
            $run($target === '' ? ['read-tree', '--empty'] : ['read-tree', $target]);
            $run(['--literal-pathspecs', 'restore', '--source=' . $head, '--staged', '--', ...$files]);
            $tree = trim($run(['write-tree'])->stdout);
            $baseline = $target === '' ? trim($repo->runOrFail(['mktree'])->stdout) : $target;
            $changed = array_values(array_filter(explode("\0", $repo->runOrFail(['diff', '--name-only', '--no-renames', '-z', $baseline, $tree, '--'])->stdout), static fn ($path) => $path !== ''));
            if (!$changed || array_diff($changed, $files)) throw new GitException('Lựa chọn này ảnh hưởng đến tệp khác (có thể do đổi tệp thành thư mục). Hãy chọn đủ các tệp liên quan.');
            $args = ['commit-tree', $tree];
            if ($target !== '') array_push($args, '-p', $target);
            array_push($args, '-m', $message);
            $commit = trim($run($args)->stdout);
            $result = $repo->runner->run(['push', '--porcelain', $url, $commit . ':refs/heads/' . $branch], $repo->path, 120, $env);
            if (!$result->isSuccess()) throw new GitException('Chưa gửi được tệp đã chọn. Repo trên máy được giữ nguyên; hãy tải lại bản xem trước để thử lại.', $result->exitCode, trim($result->stderr . "\n" . $result->stdout));
            $updated = $repo->run(['update-ref', 'refs/remotes/' . $remote . '/' . $branch, $commit]);
            return ['head' => $commit, 'branch' => $branch, 'files' => $changed,
                'warning' => $updated->isSuccess() ? null : 'Đã gửi nhưng không cập nhật được remote ref trên máy. Hãy tải lại bản xem trước.'];
        } finally {
            foreach ([$index, $index . '.lock'] as $path) {
                if (is_file($path) && !unlink($path)) error_log('Git GUI: không xóa được index tạm sau khi chọn tệp để push.');
            }
        }
    }
}
