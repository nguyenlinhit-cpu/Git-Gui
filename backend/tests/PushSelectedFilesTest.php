<?php

declare(strict_types=1);
namespace Tests;
require_once __DIR__ . '/ReadPushPreviewTest.php';

use App\Git\GitException;
use App\Git\Push\ReadPushPreview;
use App\Git\Push\PushSelectedFiles;
use PHPUnit\Framework\TestCase;

final class PushSelectedFilesTest extends TestCase
{
    use PushRepositoryFixture;

    private function preview(string $branch = 'main'): array
    {
        return (new ReadPushPreview($this->repo))->run($this->remote, 'origin', $branch, true, [], true);
    }
    private function push(array $preview, array $files, string $message = 'Selected files'): array
    {
        return (new PushSelectedFiles($this->repo))->run($this->remote, 'origin', $preview['branch'], $preview['head'], $preview['target'], $files, $message);
    }
    private function remoteFiles(string $branch = 'main'): array
    {
        $result = $this->repo->runner->run(['--git-dir=' . $this->remote, 'ls-tree', '-r', '--name-only', $branch]);
        self::assertTrue($result->isSuccess(), $result->stderr);
        return explode("\n", trim($result->stdout));
    }
    public function testPushToDestinationWithoutConfiguredRemote(): void
    {
        $this->repo->runOrFail(['remote', 'remove', 'origin']);
        $this->commit('shared.txt', 'Publish to another destination');
        $tracking = 'git-gui/owner/destination';
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, $tracking, 'main', true, [], true);
        $sent = (new PushSelectedFiles($this->repo))->run($this->remote, $tracking, 'main', $preview['head'], $preview['target'], ['shared.txt'], 'Selected source');
        self::assertContains('shared.txt', $this->remoteFiles());
        self::assertSame('', trim($this->repo->runOrFail(['remote'])->stdout));
        self::assertSame($preview['head'], trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout));
        self::assertSame($sent['head'], trim($this->repo->runOrFail(['rev-parse', 'refs/remotes/' . $tracking . '/main'])->stdout));
    }

    public function testPartialPushDoesNotPublishUnselectedHistoryOrTouchLocalState(): void
    {
        $this->commit('secret.txt', 'Do not publish this commit');
        $secretCommit = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $this->commit('public.txt', 'Latest source message');
        file_put_contents($this->repo->path . '/staged.txt', 'staged');
        $this->repo->runOrFail(['add', 'staged.txt']);
        file_put_contents($this->repo->path . '/base.txt', 'unstaged');
        $preview = $this->preview();
        $index = $this->repo->runOrFail(['ls-files', '--stage'])->stdout;
        $status = $this->repo->runOrFail(['status', '--porcelain'])->stdout;
        $sent = $this->push($preview, ['public.txt'], 'Chosen message');
        self::assertSame(['base.txt', 'public.txt'], $this->remoteFiles());
        self::assertSame($preview['head'], trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout));
        self::assertSame($preview['target'], trim($this->repo->runOrFail(['rev-parse', $sent['head'] . '^'])->stdout));
        self::assertSame(1, $this->repo->run(['merge-base', '--is-ancestor', $secretCommit, $sent['head']])->exitCode);
        self::assertSame('Chosen message', trim($this->repo->runOrFail(['show', '-s', '--format=%B', $sent['head']])->stdout));
        self::assertSame($index, $this->repo->runOrFail(['ls-files', '--stage'])->stdout);
        self::assertSame($status, $this->repo->runOrFail(['status', '--porcelain'])->stdout);
        self::assertSame('unstaged', file_get_contents($this->repo->path . '/base.txt'));
    }

    public function testUnrelatedBranchReceivesSelectedFilesWithoutReplacingItsHistory(): void
    {
        $other = $this->directory . '/unrelated';
        mkdir($other);
        $runner = $this->repo->runner;
        foreach ([['init', '-b', 'main'], ['config', 'user.name', 'Other'], ['config', 'user.email', 'other@example.invalid']] as $args) {
            self::assertTrue($runner->run($args, $other)->isSuccess());
        }
        file_put_contents($other . '/base.txt', 'Different remote content');
        file_put_contents($other . '/remote-only.txt', 'Keep remote content');
        $runner->run(['add', '.'], $other);
        self::assertTrue($runner->run(['commit', '-m', 'Independent remote root'], $other)->isSuccess());
        self::assertTrue($runner->run(['push', $this->remote, 'HEAD:refs/heads/unrelated'], $other)->isSuccess());
        $this->commit('unselected.txt', 'Do not publish');
        $preview = $this->preview('unrelated');
        self::assertSame([], $preview['conflicts']);
        $sent = $this->push($preview, ['base.txt']);
        self::assertSame(['base.txt', 'remote-only.txt'], $this->remoteFiles('unrelated'));
        self::assertSame('base', $this->repo->runOrFail(['show', $sent['head'] . ':base.txt'])->stdout);
        self::assertSame('Keep remote content', $this->repo->runOrFail(['show', $sent['head'] . ':remote-only.txt'])->stdout);
        self::assertSame($preview['target'], trim($this->repo->runOrFail(['rev-parse', $sent['head'] . '^'])->stdout));
        self::assertSame($preview['head'], trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout));
        self::assertSame(['unselected.txt'], $this->preview('unrelated')['files']);
    }
    public function testRepeatedPushListsOnlyRemainingChanges(): void
    {
        $this->commit('one.txt', 'One');
        $this->commit('two.txt', 'Two');
        $this->push($this->preview(), ['one.txt']);
        $remaining = $this->preview();
        self::assertSame(['two.txt'], $remaining['files']);
        self::assertSame([], $remaining['conflicts']);
        $this->push($remaining, ['two.txt']);
        self::assertSame(['base.txt', 'one.txt', 'two.txt'], $this->remoteFiles());
        self::assertFalse($this->preview()['canPush']);
    }
    public function testDeletionAndLiteralFilenamesAreSentExactly(): void
    {
        $this->repo->runOrFail(['rm', '--', 'base.txt']);
        $this->repo->runOrFail(['commit', '-m', 'Delete base']);
        $this->commit('[literal].txt', 'Literal');
        $this->commit('l.txt', 'Do not send');
        $this->push($this->preview(), ['base.txt', '[literal].txt']);
        self::assertSame(['[literal].txt'], $this->remoteFiles());
    }
    public function testNewBranchContainsOnlySelectedFilesAndNoSourceParents(): void
    {
        $this->commit('one.txt', 'One');
        $sent = $this->push($this->preview('feature/test'), ['one.txt']);
        self::assertSame(['one.txt'], $this->remoteFiles('feature/test'));
        self::assertSame($sent['head'], trim($this->repo->runOrFail(['rev-list', '--parents', '-n', '1', $sent['head']])->stdout));
    }
    public function testExplicitSelectionReplacesRemotePathAndPreservesOtherFiles(): void
    {
        $base = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $this->commit('local.txt', 'Local content');
        $this->repo->runOrFail(['checkout', '-b', 'other', $base]);
        $this->commit('remote-only.txt', 'Remote content');
        $this->repo->runOrFail(['push', 'origin', 'other:main']);
        $this->repo->runOrFail(['checkout', 'main']);
        $preview = $this->preview();
        self::assertSame(['local.txt'], $preview['files']);
        $this->push($preview, ['local.txt']);
        self::assertSame(['base.txt', 'local.txt', 'remote-only.txt'], $this->remoteFiles());
        $this->repo->runOrFail(['checkout', '-b', 'remote-edit', 'origin/main']);
        $this->commit('local.txt', 'Conflicting remote edit');
        $this->repo->runOrFail(['push', 'origin', 'remote-edit:main']);
        $this->repo->runOrFail(['checkout', 'main']);
        $conflict = $this->preview();
        self::assertSame([], $conflict['conflicts']);
        $sent = $this->push($conflict, ['local.txt']);
        self::assertSame('Local content', $this->repo->runOrFail(['show', $sent['head'] . ':local.txt'])->stdout);
        self::assertSame($conflict['target'], trim($this->repo->runOrFail(['rev-parse', $sent['head'] . '^'])->stdout));
        self::assertSame(['base.txt', 'local.txt', 'remote-only.txt'], $this->remoteFiles());
    }

    public function testSameSourceCodeCanBePublishedToAnotherBranchAfterMainIsUpToDate(): void
    {
        $this->commit('shared.txt', 'Same code');
        $this->repo->runOrFail(['push', 'origin', 'main']);
        self::assertFalse($this->preview()['canPush']);
        foreach (['release/one', 'release/two'] as $branch) {
            $preview = $this->preview($branch);
            self::assertTrue($preview['canPush']);
            $this->push($preview, $preview['files']);
            self::assertSame(['base.txt', 'shared.txt'], $this->remoteFiles($branch));
            self::assertFalse($this->preview($branch)['canPush']);
        }
    }

    public function testExistingTargetCanReceiveSourceContentUnchangedSinceCommonAncestor(): void
    {
        $head = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $this->repo->runOrFail(['checkout', '-b', 'different']);
        $this->commit('base.txt', 'Different branch content');
        $this->repo->runOrFail(['push', 'origin', 'different']);
        $this->repo->runOrFail(['checkout', 'main']);
        $preview = $this->preview('different');
        self::assertSame(['base.txt'], $preview['files']);
        self::assertTrue($preview['canPush']);
        $sent = $this->push($preview, ['base.txt']);
        self::assertSame('base', $this->repo->runOrFail(['show', $sent['head'] . ':base.txt'])->stdout);
        self::assertSame($preview['target'], trim($this->repo->runOrFail(['rev-parse', $sent['head'] . '^'])->stdout));
        self::assertSame($head, trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout));
    }

    public function testRemoteChangeAfterPreviewStillRequiresNewConfirmation(): void
    {
        $this->commit('local.txt', 'Local');
        $preview = $this->preview();
        $this->repo->runOrFail(['checkout', '-b', 'remote-after-preview', $preview['target']]);
        $this->commit('remote-only.txt', 'Remote');
        $this->repo->runOrFail(['push', 'origin', 'remote-after-preview:main']);
        $this->repo->runOrFail(['checkout', 'main']);
        try {
            $this->push($preview, ['local.txt']);
            self::fail('A changed target must require a fresh preview');
        } catch (GitException $error) {
            self::assertStringContainsString('thay đổi', $error->getMessage());
        }
        self::assertSame(['base.txt', 'remote-only.txt'], $this->remoteFiles());
    }
    public function testStalePreviewIsRejectedBeforePublishing(): void
    {
        $this->commit('one.txt', 'One');
        $preview = $this->preview();
        $this->commit('two.txt', 'Two');
        $this->expectException(GitException::class);
        $this->push($preview, ['one.txt']);
    }
    public function testEmptyAndInvalidSelectionsAreRejected(): void
    {
        $this->commit('one.txt', 'One');
        foreach ([[], ['../escape'], ['base.txt'], ['*'], ['one.txt', 'missing.txt']] as $files) {
            try {
                $this->push($this->preview(), $files);
                self::fail('Invalid selection accepted');
            } catch (GitException $error) {
                self::assertStringContainsString('tệp hợp lệ', $error->getMessage());
            }
        }
        self::assertSame(['base.txt'], $this->remoteFiles());
    }
    public function testRejectedPushLeavesLocalHeadUnchanged(): void
    {
        $this->commit('one.txt', 'One');
        $preview = $this->preview();
        file_put_contents($this->remote . '/hooks/pre-receive', "#!/bin/sh\nexit 1\n");
        chmod($this->remote . '/hooks/pre-receive', 0700);
        try {
            $this->push($preview, ['one.txt']);
            self::fail('Push should fail');
        } catch (GitException $error) {
            self::assertStringContainsString('giữ nguyên', $error->getMessage());
            self::assertStringContainsString('[remote rejected]', $error->stderr);
            self::assertStringContainsString('pre-receive hook declined', $error->stderr);
        }
        self::assertSame($preview['head'], trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout));
        self::assertSame(['base.txt'], $this->remoteFiles());
    }

    public function testBinaryContentIsCopiedFromCommitNotWorkingTree(): void
    {
        file_put_contents($this->repo->path . '/binary.dat', "\0\xff\x01");
        $this->repo->runOrFail(['add', 'binary.dat']);
        $this->repo->runOrFail(['commit', '-m', 'Binary']);
        $preview = $this->preview();
        file_put_contents($this->repo->path . '/binary.dat', 'Uncommitted replacement');
        $sent = $this->push($preview, ['binary.dat']);
        self::assertSame("\0\xff\x01", $this->repo->runOrFail(['show', $sent['head'] . ':binary.dat'])->stdout);
        self::assertSame('Uncommitted replacement', file_get_contents($this->repo->path . '/binary.dat'));
    }

    public function testFileToDirectorySelectionCannotDeleteUnselectedParent(): void
    {
        $this->commit('node', 'File');
        $this->repo->runOrFail(['push', 'origin', 'main']);
        $this->repo->runOrFail(['rm', 'node']);
        mkdir($this->repo->path . '/node');
        $this->commit('node/child.txt', 'Child');
        $preview = $this->preview();
        try {
            $this->push($preview, ['node/child.txt']);
            self::fail('Must reject implicit removal of an unselected file');
        } catch (GitException $error) {
            self::assertNotSame('', $error->getMessage());
        }
        self::assertSame(['base.txt', 'node'], $this->remoteFiles());
        $this->push($preview, ['node', 'node/child.txt']);
        self::assertSame(['base.txt', 'node/child.txt'], $this->remoteFiles());
    }
}
