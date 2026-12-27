<?php

declare(strict_types=1);

namespace App\GitHub\Repositories;

use App\GitHub\GhException;
use App\GitHub\GhRunner;

// Tạo repository mới trên GitHub từ repo Git local hiện tại (`gh repo create`).
final class PublishGitHubRepository
{
    public function __construct(private readonly GhRunner $runner)
    {
    }

    /**
     * @return array{name: string, visibility: string, output: string}
     * @throws GhException
     */
    public function run(string $cwd, string $name, string $visibility = 'private', bool $push = true): array
    {
        $name = trim($name);
        $parts = explode('/', $name);
        $hasInvalidPart = in_array('', $parts, true)
            || in_array('.', $parts, true)
            || in_array('..', $parts, true);
        if (
            $name === ''
            || count($parts) > 2
            || $hasInvalidPart
            || str_starts_with($parts[0], '-')
            || preg_match('/^[A-Za-z0-9_.-]+(\/[A-Za-z0-9_.-]+)?$/', $name) !== 1
        ) {
            throw new GhException('Tên repository không hợp lệ (dùng dạng ten-repo hoặc owner/ten-repo).');
        }

        $vis = strtolower(trim($visibility));
        if (!in_array($vis, ['public', 'private'], true)) {
            throw new GhException('Chế độ hiển thị chỉ hỗ trợ public hoặc private.');
        }

        $args = ['repo', 'create', $name, '--source=.', '--remote=origin', '--' . $vis];
        if ($push) {
            $args[] = '--push';
        }

        $result = $this->runner->run($args, $cwd, 60);
        if (!$result->isSuccess()) {
            $err = trim($result->stderr !== '' ? $result->stderr : $result->stdout);
            throw new GhException(
                $err !== '' ? $err : "Không tạo được repository {$name} trên GitHub.",
                $result->exitCode,
                $result->stderr,
            );
        }

        return [
            'name' => $name,
            'visibility' => $vis,
            'output' => trim($result->stdout . "\n" . $result->stderr),
        ];
    }
}
