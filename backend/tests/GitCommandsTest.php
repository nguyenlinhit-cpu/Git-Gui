<?php

declare(strict_types=1);

namespace Tests;

use App\Git\Blame\ReadLineAuthors;
use App\Git\Commit\CreateCommit;
use App\Git\Diff\CompareChanges;
use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitResult;
use App\Git\GitRunner;
use App\Git\History\ReadCommitHistory;
use App\Git\Identity\ConfigureGitIdentity;
use App\Git\RepositoryFiles\BrowseRepositoryFiles;
use App\Git\RepositoryFiles\RestoreRepositoryFiles;
use App\Git\Setup\InitializeRepository;
use App\Git\WorkingTree\ReadWorkingTreeStatus;
use App\Git\WorkingTree\StageChanges;
use PHPUnit\Framework\TestCase;

final class GitCommandsTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    private GitRunner $runner;

    private string $globalConfig;

    public function testExplorerAndRestore(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'a[1]', "old\n");
        $this->write($repo, 'b', 'old');
        (new StageChanges($repo))->run([], true);
        $hash = (new CreateCommit($repo))->run('initial')->hash;
        self::assertCount(2, (new CompareChanges($repo))->run('commit', null, $hash)->files);

        $this->write($repo, 'a[1]', 'new');
        $this->write($repo, 'b', 'new');
        (new StageChanges($repo))->run([], true);
        (new CreateCommit($repo))->run('second');
        $this->write($repo, 'new.txt', 'new');
        $explorer = new BrowseRepositoryFiles($repo);
        self::assertEqualsCanonicalizing(['a[1]', 'b', 'new.txt'], $explorer->run()['files']);
        self::assertSame('new', $explorer->run('new.txt')['code']);

        $restore = new RestoreRepositoryFiles($repo);
        $restore->run('file', $hash, 'a[1]');
        self::assertSame("old\n", $explorer->run('a[1]')['code']);
        self::assertSame('new', $explorer->run('b')['code']);
        self::assertSame(['a[1]'], (new ReadWorkingTreeStatus($repo))->run()->toArray()['staged']);
        (new CreateCommit($repo))->run('restore one');
        $restore->run('repo', $hash);
        self::assertSame('old', $explorer->run('b')['code']);
        self::assertSame('new', $explorer->run('new.txt')['code']);
        $this->expectException(GitException::class);
        $this->expectExceptionMessage('commit hoặc stash');
        $restore->run('repo', $hash);
    }

    public function testRestoreRepoRecoversDeletedFileIntoExplorer(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'keep.txt', "keep\n");
        $this->write($repo, 'deleted.txt', "restored content\n");
        (new StageChanges($repo))->run([], true);
        $hash = (new CreateCommit($repo))->run('with deleted file')->hash;

        $repo->runOrFail(['rm', 'deleted.txt']);
        $this->write($repo, 'later.txt', "later\n");
        (new StageChanges($repo))->run([], true);
        (new CreateCommit($repo))->run('remove file and add later');

        $explorer = new BrowseRepositoryFiles($repo);
        self::assertEqualsCanonicalizing(['keep.txt', 'later.txt'], $explorer->run()['files']);

        (new RestoreRepositoryFiles($repo))->run('repo', $hash);
        self::assertEqualsCanonicalizing(['keep.txt', 'deleted.txt'], $explorer->run()['files']);
        self::assertSame("restored content\n", $explorer->run('deleted.txt')['code']);
    }

    public function testRestoreSelectedFilesChecksEveryPathBeforeWriting(): void
    {
        $repo = $this->makeRepo();
        foreach (['a[1]', 'b', 'outside'] as $path) {
            $this->write($repo, $path, 'old');
        }
        (new StageChanges($repo))->run([], true);
        $hash = (new CreateCommit($repo))->run('old')->hash;
        foreach (['a[1]', 'b', 'outside', 'added'] as $path) {
            $this->write($repo, $path, 'new');
        }
        (new StageChanges($repo))->run([], true);
        (new CreateCommit($repo))->run('new');
        $this->write($repo, 'outside', 'local');
        $this->write($repo, 'untracked', 'untracked');
        $restore = new RestoreRepositoryFiles($repo);
        self::assertEqualsCanonicalizing(['a[1]', 'b', 'outside', 'added'], $restore->listTrackedFiles());

        foreach ([['outside', 'commit hoặc stash'], ['added', 'không tồn tại'], ['untracked', 'Git theo dõi']] as [$path, $error]) {
            try {
                $restore->run('files', $hash, null, ['a[1]', $path]);
                self::fail('Restore accepted ' . $path);
            } catch (GitException $exception) {
                self::assertStringContainsString($error, $exception->getMessage());
                self::assertSame('new', file_get_contents($repo->path . '/a[1]'));
            }
        }
        $restore->run('files', $hash, null, ['a[1]', 'b', 'a[1]']);
        self::assertSame('old', file_get_contents($repo->path . '/a[1]'));
        self::assertSame('old', file_get_contents($repo->path . '/b'));
        self::assertSame('local', file_get_contents($repo->path . '/outside'));
        self::assertEqualsCanonicalizing(['a[1]', 'b'], (new ReadWorkingTreeStatus($repo))->run()->toArray()['staged']);
    }

    public function testRestoreProtectsIgnoredFilesAndLocalChanges(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'old', 'tracked');
        (new StageChanges($repo))->run([], true);
        $hash = (new CreateCommit($repo))->run('first')->hash;
        $repo->runOrFail(['rm', 'old']);
        $this->write($repo, '.gitignore', "old\n");
        (new StageChanges($repo))->run([], true);
        (new CreateCommit($repo))->run('second');
        $this->write($repo, 'old', 'private');
        foreach (['old', '../outside', '.git/config'] as $file) {
            try {
                (new BrowseRepositoryFiles($repo))->run($file);
                self::fail('Explorer accepted ' . $file);
            } catch (GitException) {
                self::assertFileExists($repo->path . '/old');
            }
        }
        $this->expectException(GitException::class);
        $this->expectExceptionMessage('ghi đè');
        try {
            (new RestoreRepositoryFiles($repo))->run('repo', $hash);
        } finally {
            self::assertSame('private', file_get_contents($repo->path . '/old'));
        }
    }

    protected function setUp(): void
    {
        $this->runner = new GitRunner((new GitLocator(['git_path' => null]))->locate());

        // Cô lập cấu hình: không đọc/ghi ~/.gitconfig hay /etc/gitconfig thật của máy.
        $this->globalConfig = $this->makeDir() . DIRECTORY_SEPARATOR . 'gitconfig';
        touch($this->globalConfig);
        putenv('GIT_CONFIG_GLOBAL=' . $this->globalConfig);
        putenv('GIT_CONFIG_NOSYSTEM=1');
    }

    protected function tearDown(): void
    {
        putenv('GIT_CONFIG_GLOBAL');
        putenv('GIT_CONFIG_NOSYSTEM');
        foreach ($this->tempDirs as $dir) {
            $this->removeDir($dir);
        }
        $this->tempDirs = [];
    }

    public function testStatusGroupsStagedUnstagedAndUntracked(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'tracked.txt', "one\n");
        (new StageChanges($repo))->run(['tracked.txt']);
        (new CreateCommit($repo))->run('init');

        $this->write($repo, 'tracked.txt', "two\n");
        $this->write($repo, 'new.txt', "new\n");

        $status = (new ReadWorkingTreeStatus($repo))->run()->toArray();
        self::assertSame('tracked.txt', $status['unstaged'][0] ?? null);
        self::assertSame('new.txt', $status['untracked'][0] ?? null);

        (new StageChanges($repo))->run(['tracked.txt']);
        $status = (new ReadWorkingTreeStatus($repo))->run()->toArray();
        self::assertContains('tracked.txt', $status['staged']);
        self::assertNotContains('tracked.txt', $status['unstaged']);
    }

    public function testInitCreatesRepoThatCanAddAndCommit(): void
    {
        $dir = $this->makeDir();
        self::assertFalse($this->runner->isRepository($dir));

        $repo = (new InitializeRepository($this->runner))->run($dir, 'main');
        self::assertTrue($this->runner->isRepository($dir));
        self::assertSame('refs/heads/main', trim($this->git($dir, 'symbolic-ref', 'HEAD')->stdout));

        $this->configureUser($dir);
        $this->write($repo, 'a.txt', "a\n");
        (new StageChanges($repo))->run([], true);
        $commit = (new CreateCommit($repo))->run('first');
        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $commit->hash);
        self::assertSame('main', (new ReadWorkingTreeStatus($repo))->run()->branch);
    }

    public function testCommitRequiresIdentityUntilGlobalConfigIsSet(): void
    {
        $repo = (new InitializeRepository($this->runner))->run($this->makeDir());
        $this->write($repo, 'a.txt', "a\n");
        (new StageChanges($repo))->run([], true);

        $identity = new ConfigureGitIdentity($this->runner);
        self::assertFalse($identity->get($repo->path)['configured']);

        try {
            (new CreateCommit($repo))->run('first');
            self::fail('Phải báo lỗi khi chưa có user.name/user.email.');
        } catch (GitException $ex) {
            self::assertStringContainsString('user.name và user.email', $ex->getMessage());
        }
        self::assertFalse($this->runner->run(['rev-parse', '--verify', '-q', 'HEAD'], $repo->path)->isSuccess());

        $saved = $identity->setGlobal('  Nguyễn Văn A ', 'a@example.test');
        self::assertSame(['name' => 'Nguyễn Văn A', 'email' => 'a@example.test', 'configured' => true], $saved);
        self::assertStringContainsString('a@example.test', (string) file_get_contents($this->globalConfig));

        $commit = (new CreateCommit($repo))->run('first');
        self::assertSame('Nguyễn Văn A', (new ReadCommitHistory($repo))->run()[0]->author);
        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $commit->hash);
    }

    public function testCommitReportsOnlyMissingEmail(): void
    {
        $repo = (new InitializeRepository($this->runner))->run($this->makeDir());
        $this->git($repo->path, 'config', 'user.name', 'Local Name');

        $this->expectException(GitException::class);
        $this->expectExceptionMessage('Chưa cấu hình user.email.');
        (new CreateCommit($repo))->run('first', false, true);
    }

    public function testLogOnRepoWithoutCommitsIsEmpty(): void
    {
        $repo = (new InitializeRepository($this->runner))->run($this->makeDir());

        self::assertSame([], (new ReadCommitHistory($repo))->run());
    }

    public function testCommitWithNothingStagedExplainsWhy(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'a.txt', "a\n");

        try {
            (new CreateCommit($repo))->run('first');
            self::fail('Phải báo lỗi khi chưa add file nào.');
        } catch (GitException $ex) {
            self::assertSame('Không có gì để commit. Hãy add file trước.', $ex->getMessage());
            self::assertStringContainsString('nothing added to commit', $ex->stderr);
        }
    }

    public function testSetGlobalIdentityRejectsInvalidInput(): void
    {
        $identity = new ConfigureGitIdentity($this->runner);
        $bad = [['', 'a@example.test'], ["A\nB", 'a@example.test'], ['A <x>', 'a@example.test'],
            ['A', ''], ['A', 'khong-co-a-cong'], ['A', 'a b@example.test']];

        foreach ($bad as [$name, $email]) {
            try {
                $identity->setGlobal($name, $email);
                self::fail("Phải từ chối: {$name} / {$email}");
            } catch (GitException) {
                self::assertFalse($identity->get()['configured']);
            }
        }
    }

    public function testInitWithAddAllStagesFilesAndRespectsGitignore(): void
    {
        $dir = $this->makeDir();
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'a.txt', "a\n");
        file_put_contents($dir . DIRECTORY_SEPARATOR . '.gitignore', "*.log\n");
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'debug.log', "x\n");

        $result = (new InitializeRepository($this->runner))->runWithAddAll($dir);

        self::assertNull($result['addError']);
        self::assertSame($dir, $result['repository']->path);
        self::assertSame(['.gitignore', 'a.txt'], $result['staged']);
    }

    public function testInitRejectsExistingRepoAndSubdirectory(): void
    {
        $repo = $this->makeRepo();
        $sub = $repo->path . DIRECTORY_SEPARATOR . 'sub';
        mkdir($sub);

        foreach ([$repo->path, $sub] as $dir) {
            try {
                (new InitializeRepository($this->runner))->run($dir);
                self::fail('Phải báo lỗi khi init trong repo có sẵn: ' . $dir);
            } catch (GitException $ex) {
                self::assertStringContainsString('đã nằm trong một repo', $ex->getMessage());
            }
        }
    }

    public function testInitRejectsInvalidBranchName(): void
    {
        $dir = $this->makeDir();

        foreach (['-x', 'bad name', 'a..b'] as $branch) {
            try {
                (new InitializeRepository($this->runner))->run($dir, $branch);
                self::fail('Phải báo lỗi với tên nhánh: ' . $branch);
            } catch (GitException) {
                self::assertFalse($this->runner->isRepository($dir));
            }
        }
    }

    public function testStatusBranchOnRepoWithoutCommits(): void
    {
        $dir = $this->makeDir();
        $repo = (new InitializeRepository($this->runner))->run($dir, 'dev');

        $status = (new ReadWorkingTreeStatus($repo))->run();
        self::assertSame('dev', $status->branch);
        self::assertNull($status->upstream);
    }

    public function testStatusParsesUpstreamAheadBehindAndDetached(): void
    {
        $origin = $this->makeRepo();
        $this->git($origin->path, 'commit', '-q', '--allow-empty', '-m', 'base');
        $branch = trim($this->git($origin->path, 'branch', '--show-current')->stdout);

        $cloneDir = $this->makeDir();
        $this->git($cloneDir, 'clone', '-q', $origin->path, '.');
        $this->configureUser($cloneDir);
        $clone = new GitRepository($this->runner, $cloneDir);

        $this->git($cloneDir, 'commit', '-q', '--allow-empty', '-m', 'local');
        $this->git($origin->path, 'commit', '-q', '--allow-empty', '-m', 'remote 1');
        $this->git($origin->path, 'commit', '-q', '--allow-empty', '-m', 'remote 2');
        $this->git($cloneDir, 'fetch', '-q');

        $status = (new ReadWorkingTreeStatus($clone))->run();
        self::assertSame($branch, $status->branch);
        self::assertSame('origin/' . $branch, $status->upstream);
        self::assertSame(1, $status->ahead);
        self::assertSame(2, $status->behind);

        $this->git($cloneDir, 'checkout', '-q', '--detach');
        $status = (new ReadWorkingTreeStatus($clone))->run();
        self::assertNull($status->branch);
        self::assertNull($status->upstream);
    }

    public function testStatusParsesRenameAndBranch(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'old.txt', "content\n");
        (new StageChanges($repo))->run(['old.txt']);
        (new CreateCommit($repo))->run('init');

        $this->git($repo->path, 'mv', 'old.txt', 'new-name.txt');
        $status = (new ReadWorkingTreeStatus($repo))->run();

        self::assertNotNull($status->branch);
        self::assertCount(1, $status->entries);
        self::assertSame('new-name.txt', $status->entries[0]->path);
        self::assertSame('old.txt', $status->entries[0]->oldPath);
    }

    public function testAddAllAndUpdate(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'tracked.txt', "one\n");
        (new StageChanges($repo))->run(['tracked.txt']);
        (new CreateCommit($repo))->run('init');

        $this->write($repo, 'tracked.txt', "two\n");
        $this->write($repo, 'fresh.txt', "fresh\n");

        $all = (new StageChanges($repo))->run([], true);
        self::assertSame('all', $all['mode']);
        $status = (new ReadWorkingTreeStatus($repo))->run()->toArray();
        self::assertContains('tracked.txt', $status['staged']);
        self::assertContains('fresh.txt', $status['staged']);

        $this->git($repo->path, 'reset', '--hard', 'HEAD');
        unlink($repo->path . DIRECTORY_SEPARATOR . 'tracked.txt');
        $this->write($repo, 'fresh.txt', "fresh\n");

        $update = (new StageChanges($repo))->run([], false, true);
        self::assertSame('update', $update['mode']);
        $status = (new ReadWorkingTreeStatus($repo))->run()->toArray();
        self::assertContains('tracked.txt', $status['staged']);
        self::assertNotContains('fresh.txt', $status['staged']);
    }

    public function testCommitReturnsHashAndLogCanFilterByPath(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'a.txt', "a1\n");
        (new StageChanges($repo))->run(['a.txt']);
        $first = (new CreateCommit($repo))->run('first commit');

        $this->write($repo, 'a.txt', "a2\n");
        $this->write($repo, 'b.txt', "b1\n");
        (new StageChanges($repo))->run([], true);
        $second = (new CreateCommit($repo))->run("second commit\n\nbody line");

        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $second->hash);
        self::assertNotSame($first->hash, $second->hash);

        $log = (new ReadCommitHistory($repo))->run();
        self::assertCount(2, $log);
        self::assertSame('second commit', $log[0]->subject);
        self::assertSame('body line', $log[0]->body);
        self::assertSame('first commit', $log[1]->subject);

        $limited = (new ReadCommitHistory($repo))->run(1, 1);
        self::assertCount(1, $limited);
        self::assertSame('first commit', $limited[0]->subject);

        $byPath = (new ReadCommitHistory($repo))->run(20, 0, null, 'b.txt');
        self::assertCount(1, $byPath);
        self::assertSame('second commit', $byPath[0]->subject);
    }

    public function testCommitRejectsEmptyMessage(): void
    {
        $repo = $this->makeRepo();

        $this->expectException(GitException::class);
        (new CreateCommit($repo))->run('   ');
    }

    public function testDiffWorktreeStagedAndBetweenCommits(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'file.txt', "one\n");
        (new StageChanges($repo))->run(['file.txt']);
        (new CreateCommit($repo))->run('first');

        $this->write($repo, 'file.txt', "two\n");
        $worktree = (new CompareChanges($repo))->run();
        self::assertStringContainsString('+two', $worktree->raw);
        self::assertSame('file.txt', $worktree->files[0]->path ?? null);
        self::assertSame(1, $worktree->files[0]->additions ?? 0);
        self::assertSame(1, $worktree->files[0]->deletions ?? 0);

        $stagedBefore = (new CompareChanges($repo))->run('staged');
        self::assertSame('', $stagedBefore->raw);

        (new StageChanges($repo))->run(['file.txt']);
        $stagedAfter = (new CompareChanges($repo))->run('staged');
        self::assertStringContainsString('+two', $stagedAfter->raw);

        (new CreateCommit($repo))->run('second');
        $between = (new CompareChanges($repo))->run('commits', 'HEAD~1', 'HEAD');
        self::assertStringContainsString('+two', $between->raw);
        self::assertNotEmpty($between->files[0]->hunks ?? []);
    }

    public function testBlameReturnsAuthorsAndContents(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'blame.txt', "line one\nline two\n");
        (new StageChanges($repo))->run(['blame.txt']);
        (new CreateCommit($repo))->run('initial');

        $this->write($repo, 'blame.txt', "line one\nline two edited\n");
        (new StageChanges($repo))->run(['blame.txt']);
        (new CreateCommit($repo))->run('edit second');

        $lines = (new ReadLineAuthors($repo))->run('blame.txt');
        self::assertCount(2, $lines);
        self::assertSame('line one', $lines[0]->content);
        self::assertSame('line two edited', $lines[1]->content);
        self::assertSame('Test User', $lines[0]->author);
        self::assertSame('probe@example.test', $lines[1]->email);
        self::assertSame(1, $lines[0]->finalLine);
        self::assertSame(2, $lines[1]->finalLine);

        $range = (new ReadLineAuthors($repo))->run('blame.txt', 2, 2);
        self::assertCount(1, $range);
        self::assertSame('line two edited', $range[0]->content);
    }

    public function testInvalidRevisionAndEmptyAddAreRejected(): void
    {
        $repo = $this->makeRepo();

        try {
            (new ReadCommitHistory($repo))->run(20, 0, '--all');
            self::fail('Revision bắt đầu bằng - phải bị chặn.');
        } catch (GitException $ex) {
            self::assertStringContainsString("dấu '-'", $ex->getMessage());
        }

        $this->expectException(GitException::class);
        (new StageChanges($repo))->run([]);
    }

    private function makeRepo(): GitRepository
    {
        $dir = $this->makeDir();
        $this->git($dir, 'init', '-q');
        $this->configureUser($dir);

        return new GitRepository($this->runner, $dir);
    }

    private function makeDir(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gitgui_cmd_' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    private function configureUser(string $dir): void
    {
        $this->git($dir, 'config', 'user.name', 'Test User');
        $this->git($dir, 'config', 'user.email', 'probe@example.test');
        $this->git($dir, 'config', 'core.autocrlf', 'false');
        $this->git($dir, 'config', 'commit.gpgsign', 'false');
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
