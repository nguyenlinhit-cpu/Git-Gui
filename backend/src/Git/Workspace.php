<?php
declare(strict_types=1);

namespace App\Git;

final class Workspace
{
    public function __construct(private GitRunner $runner, private string $root)
    {
        if (realpath(rtrim($this->git(['rev-parse', '--show-toplevel']), "\r\n")) !== $root) {
            throw new GitException('Hãy chọn thư mục gốc của repo.');
        }
    }

    private function git(array $args): string
    {
        $result = $this->runner->run(['--literal-pathspecs', ...$args], $this->root);
        if (!$result->isSuccess()) {
            throw new GitException(trim($result->stderr) ?: 'Git không thực hiện được thao tác.');
        }
        return $result->stdout;
    }

    private function paths(array $args): array
    {
        $out = $this->git($args);
        return $out === '' ? [] : explode("\0", rtrim($out, "\0"));
    }

    public function files(): array
    {
        $paths = $this->paths(['ls-files', '-z', '--cached', '--others', '--exclude-standard']);
        return array_values(array_unique(array_filter($paths, function ($path) {
            $file = $this->root . '/' . $path;
            return !is_link($file) && is_file($file) && realpath($file) === str_replace('/', DIRECTORY_SEPARATOR, $file);
        })));
    }

    public function read(string $path): string
    {
        if (!in_array($path, $this->files(), true)) {
            throw new GitException('File không có trong cây thư mục.');
        }
        $code = file_get_contents($this->root . '/' . $path, false, null, 0, 524289);
        if ($code === false || strlen($code) > 524288 || str_contains($code, "\0") || !preg_match('//u', $code)) {
            throw new GitException('Chỉ xem được file văn bản UTF-8 tối đa 512 KiB.');
        }
        return $code;
    }

    public function restore(string $hash, ?string $path): void
    {
        if (!preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/', $hash)
            || trim($this->git(['cat-file', '-t', $hash])) !== 'commit') {
            throw new GitException('Commit không hợp lệ.');
        }
        $scope = $path ?? '.';
        $tracked = array_fill_keys($this->paths(['ls-files', '-z']), true);
        if ($path !== null && !isset($tracked[$path])) {
            throw new GitException('Chọn một file đang được Git theo dõi.');
        }
        if ($this->git(['status', '--porcelain', '-z', '--untracked-files=no', '--', $scope]) !== '') {
            throw new GitException('Hãy commit hoặc stash thay đổi trong phạm vi đã chọn trước khi khôi phục.');
        }
        $targets = $this->paths(['ls-tree', '-rz', '--name-only', $hash, '--', $scope]);
        if ($path !== null && $targets !== [$path]) {
            throw new GitException('File không tồn tại ở commit này.');
        }
        // Protect untracked and ignored files, including symlink ancestors.
        foreach ($targets as $target) {
            $current = $this->root;
            foreach (explode('/', $target) as $part) {
                $current .= '/' . $part;
                if ($current === $this->root . '/' . $target && isset($tracked[$target])) {
                    continue;
                }
                if (is_link($current) || (file_exists($current) &&
                    (!is_dir($current) || $current === $this->root . '/' . $target))) {
                    throw new GitException("Không thể ghi đè đường dẫn có sẵn: $target");
                }
            }
        }
        $this->git(['restore', '--source=' . $hash, '--staged', '--worktree', '--', $scope]);
    }
}
