<?php

declare(strict_types=1);

namespace App\Git\Commands;

use App\Git\Dto\BlameLine;
use App\Git\GitException;
use App\Git\GitRepository;

// Chức năng `git blame`: parse output --line-porcelain thành từng dòng có tác giả.
final class BlameCommand
{
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * @return list<BlameLine>
     * @throws GitException
     */
    public function run(
        string $file,
        ?int $lineStart = null,
        ?int $lineEnd = null,
        ?string $revision = null,
    ): array {
        GitRepository::assertPath($file, 'File blame');

        $args = ['blame', '--line-porcelain'];

        if ($lineStart !== null) {
            $start = max(1, $lineStart);
            $end = $lineEnd === null ? $start : max($start, $lineEnd);
            $args[] = '-L';
            $args[] = $start . ',' . $end;
        }

        if ($revision !== null) {
            $args[] = GitRepository::assertRevision($revision, 'Revision blame');
        }

        $args[] = '--';
        $args[] = $file;

        return $this->parse($this->repository->runOrFail($args)->stdout);
    }

    private function parse(string $raw): array
    {
        $lines = [];
        $current = null;

        foreach (explode("\n", $raw) as $line) {
            if (preg_match('/^(\^?)([0-9a-f]{40}|[0-9a-f]{64}) (\d+) (\d+)(?: (\d+))?$/', $line, $match) === 1) {
                $this->flush($current, $lines);
                $current = [
                    'hash' => $match[2],
                    'originalLine' => (int) $match[3],
                    'finalLine' => (int) $match[4],
                    'boundary' => $match[1] === '^',
                    'author' => '',
                    'email' => '',
                    'authorTime' => 0,
                    'summary' => '',
                    'content' => null,
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (str_starts_with($line, "\t")) {
                $current['content'] = substr($line, 1);
                $this->flush($current, $lines);

                continue;
            }

            $parts = explode(' ', $line, 2);
            if (count($parts) !== 2) {
                continue;
            }

            [$key, $value] = $parts;
            switch ($key) {
                case 'author':
                    $current['author'] = $value;
                    break;
                case 'author-mail':
                    $current['email'] = trim($value, '<>');
                    break;
                case 'author-time':
                    $current['authorTime'] = (int) $value;
                    break;
                case 'summary':
                    $current['summary'] = $value;
                    break;
            }
        }

        // Dòng cuối cùng có thể chưa flush nếu output không kết thúc bằng newline.
        $this->flush($current, $lines);

        return $lines;
    }

    /**
     * @param array{hash: string, originalLine: int, finalLine: int, boundary: bool, author: string, email: string, authorTime: int, summary: string, content: string|null}|null $current
     * @param list<BlameLine> $lines
     */
    private function flush(?array &$current, array &$lines): void
    {
        if ($current === null || $current['content'] === null) {
            return;
        }

        $lines[] = new BlameLine(
            $current['hash'],
            $current['originalLine'],
            $current['finalLine'],
            $current['author'],
            $current['email'],
            $current['authorTime'],
            $current['summary'],
            $current['content'],
            $current['boundary'],
        );
        $current = null;
    }
}
