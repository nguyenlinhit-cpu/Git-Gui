<?php

declare(strict_types=1);

namespace Tests;

use App\Git\Commands\AddCommand;
use App\Git\Commands\BlameCommand;
use App\Git\Commands\CommitCommand;
use App\Git\Commands\DiffCommand;
use App\Git\Commands\LogCommand;
use App\Git\Commands\StatusCommand;
use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitResult;
use App\Git\GitRunner;
use PHPUnit\Framework\TestCase;

final class GitCommandsTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    private GitRunner $runner;

    protected function setUp(): void
    {
        $this->runner = new GitRunner((new GitLocator(['git_path' => null]))->locate());
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeDir($dir);
        }
        $this->tempDirs = [];
    }

    public function testStatusGroupsStagedUnstagedAndUntracked(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'tracked.txt', "one\n");
        (new AddCommand($repo))->run(['tracked.txt']);
        (new CommitCommand($repo))->run('init');

        $this->write($repo, 'tracked.txt', "two\n");
        $this->write($repo, 'new.txt', "new\n");

        $status = (new StatusCommand($repo))->run()->toArray();
        self::assertSame('tracked.txt', $status['unstaged'][0] ?? null);
        self::assertSame('new.txt', $status['untracked'][0] ?? null);

        (new AddCommand($repo))->run(['tracked.txt']);
        $status = (new StatusCommand($repo))->run()->toArray();
        self::assertContains('tracked.txt', $status['staged']);
        self::assertNotContains('tracked.txt', $status['unstaged']);
    }

    public function testStatusParsesRenameAndBranch(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'old.txt', "content\n");
        (new AddCommand($repo))->run(['old.txt']);
        (new CommitCommand($repo))->run('init');

        $this->git($repo->path, 'mv', 'old.txt', 'new-name.txt');
        $status = (new StatusCommand($repo))->run();

        self::assertNotNull($status->branch);
        self::assertCount(1, $status->entries);
        self::assertSame('new-name.txt', $status->entries[0]->path);
        self::assertSame('old.txt', $status->entries[0]->oldPath);
    }

    public function testAddAllAndUpdate(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'tracked.txt', "one\n");
        (new AddCommand($repo))->run(['tracked.txt']);
        (new CommitCommand($repo))->run('init');

        $this->write($repo, 'tracked.txt', "two\n");
        $this->write($repo, 'fresh.txt', "fresh\n");

        $all = (new AddCommand($repo))->run([], true);
        self::assertSame('all', $all['mode']);
        $status = (new StatusCommand($repo))->run()->toArray();
        self::assertContains('tracked.txt', $status['staged']);
        self::assertContains('fresh.txt', $status['staged']);

        $this->git($repo->path, 'reset', '--hard', 'HEAD');
        unlink($repo->path . DIRECTORY_SEPARATOR . 'tracked.txt');
        $this->write($repo, 'fresh.txt', "fresh\n");

        $update = (new AddCommand($repo))->run([], false, true);
        self::assertSame('update', $update['mode']);
        $status = (new StatusCommand($repo))->run()->toArray();
        self::assertContains('tracked.txt', $status['staged']);
        self::assertNotContains('fresh.txt', $status['staged']);
    }

    public function testCommitReturnsHashAndLogCanFilterByPath(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'a.txt', "a1\n");
        (new AddCommand($repo))->run(['a.txt']);
        $first = (new CommitCommand($repo))->run('first commit');

        $this->write($repo, 'a.txt', "a2\n");
        $this->write($repo, 'b.txt', "b1\n");
        (new AddCommand($repo))->run([], true);
        $second = (new CommitCommand($repo))->run("second commit\n\nbody line");

        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $second->hash);
        self::assertNotSame($first->hash, $second->hash);

        $log = (new LogCommand($repo))->run();
        self::assertCount(2, $log);
        self::assertSame('second commit', $log[0]->subject);
        self::assertSame('body line', $log[0]->body);
        self::assertSame('first commit', $log[1]->subject);

        $limited = (new LogCommand($repo))->run(1, 1);
        self::assertCount(1, $limited);
        self::assertSame('first commit', $limited[0]->subject);

        $byPath = (new LogCommand($repo))->run(20, 0, null, 'b.txt');
        self::assertCount(1, $byPath);
        self::assertSame('second commit', $byPath[0]->subject);
    }

    public function testCommitRejectsEmptyMessage(): void
    {
        $repo = $this->makeRepo();

        $this->expectException(GitException::class);
        (new CommitCommand($repo))->run('   ');
    }

    public function testDiffWorktreeStagedAndBetweenCommits(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'file.txt', "one\n");
        (new AddCommand($repo))->run(['file.txt']);
        (new CommitCommand($repo))->run('first');

        $this->write($repo, 'file.txt', "two\n");
        $worktree = (new DiffCommand($repo))->run();
        self::assertStringContainsString('+two', $worktree->raw);
        self::assertSame('file.txt', $worktree->files[0]->path ?? null);
        self::assertSame(1, $worktree->files[0]->additions ?? 0);
        self::assertSame(1, $worktree->files[0]->deletions ?? 0);

        $stagedBefore = (new DiffCommand($repo))->run('staged');
        self::assertSame('', $stagedBefore->raw);

        (new AddCommand($repo))->run(['file.txt']);
        $stagedAfter = (new DiffCommand($repo))->run('staged');
        self::assertStringContainsString('+two', $stagedAfter->raw);

        (new CommitCommand($repo))->run('second');
        $between = (new DiffCommand($repo))->run('commits', 'HEAD~1', 'HEAD');
        self::assertStringContainsString('+two', $between->raw);
        self::assertNotEmpty($between->files[0]->hunks ?? []);
    }

    public function testBlameReturnsAuthorsAndContents(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'blame.txt', "line one\nline two\n");
        (new AddCommand($repo))->run(['blame.txt']);
        (new CommitCommand($repo))->run('initial');

        $this->write($repo, 'blame.txt', "line one\nline two edited\n");
        (new AddCommand($repo))->run(['blame.txt']);
        (new CommitCommand($repo))->run('edit second');

        $lines = (new BlameCommand($repo))->run('blame.txt');
        self::assertCount(2, $lines);
        self::assertSame('line one', $lines[0]->content);
        self::assertSame('line two edited', $lines[1]->content);
        self::assertSame('Test User', $lines[0]->author);
        self::assertSame('probe@example.test', $lines[1]->email);
        self::assertSame(1, $lines[0]->finalLine);
        self::assertSame(2, $lines[1]->finalLine);

        $range = (new BlameCommand($repo))->run('blame.txt', 2, 2);
        self::assertCount(1, $range);
        self::assertSame('line two edited', $range[0]->content);
    }

    public function testInvalidRevisionAndEmptyAddAreRejected(): void
    {
        $repo = $this->makeRepo();

        try {
            (new LogCommand($repo))->run(20, 0, '--all');
            self::fail('Revision bắt đầu bằng - phải bị chặn.');
        } catch (GitException $ex) {
            self::assertStringContainsString("dấu '-'", $ex->getMessage());
        }

        $this->expectException(GitException::class);
        (new AddCommand($repo))->run([]);
    }

    private function makeRepo(): GitRepository
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gitgui_cmd_' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        $this->git($dir, 'init', '-q');
        $this->git($dir, 'config', 'user.name', 'Test User');
        $this->git($dir, 'config', 'user.email', 'probe@example.test');
        $this->git($dir, 'config', 'core.autocrlf', 'false');
        $this->git($dir, 'config', 'commit.gpgsign', 'false');

        return new GitRepository($this->runner, $dir);
    }

    private function write(GitRepository $repo, string $name, string $content): void
    {
        file_put_contents($repo->path . DIRECTORY_SEPARATOR . $name, $content);
    }

    private function git(string $cwd, string ...$args): GitResult
    {
        $result = $this->runner->run($args, $cwd);
        self::assertTrue($result->isSuccess(), $result->stderr);

        return $result;
    }

    // Xóa đệ quy; chmod trước vì file trong .git có thể là chỉ-đọc (Windows).
    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $path = $item->getPathname();
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($path);
            } else {
                @chmod($path, 0666);
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
