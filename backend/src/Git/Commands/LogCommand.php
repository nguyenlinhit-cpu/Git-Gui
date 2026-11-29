<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\Dto\LogEntry;
use App\Git\GitException;
use App\Git\GitRepository;

// Chức năng `git log`: trả về danh sách commit, có thể lọc theo revision/path.
final class LogCommand
{
    // Dùng ký tự điều khiển làm delimiter để subject/body chứa newline vẫn parse được.
    private const FORMAT = '%H%x1F%h%x1F%an%x1F%ae%x1F%aI%x1F%s%x1F%b%x1E';

    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * @return list<LogEntry>
     * @throws GitException
     */
    public function run(
        int $limit = 20,
        int $skip = 0,
        ?string $revision = null,
        ?string $path = null,
    ): array {
        $limit = max(1, min($limit, 1000));
        $skip = max(0, $skip);

        $args = [
            'log',
            '--no-color',
            '--pretty=format:' . self::FORMAT,
            '-n',
            (string) $limit,
            '--skip=' . $skip,
        ];

        if ($revision !== null) {
            $args[] = GitRepository::assertRevision($revision, 'Revision log');
        }

        if ($path !== null) {
            $args[] = '--';
            $args[] = GitRepository::assertPath($path, 'Path log');
        }

        $raw = $this->repository->runOrFail($args)->stdout;
        $entries = [];

        foreach (explode("\x1E", $raw) as $record) {
            $record = ltrim($record, "\r\n");
            if ($record === '') {
                continue;
            }

            $fields = explode("\x1F", $record, 7);
            if (count($fields) < 7) {
                continue;
            }

            $entries[] = new LogEntry(
                $fields[0],
                $fields[1],
                $fields[2],
                $fields[3],
                $fields[4],
                $fields[5],
                rtrim($fields[6], "\r\n"),
            );
        }

        return $entries;
    }
}
