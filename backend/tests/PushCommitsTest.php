<?php

declare(strict_types=1);
namespace Tests;

require_once __DIR__ . '/ReadPushPreviewTest.php';

use App\Git\GitException;
use App\Git\Push\ReadPushPreview;
use App\Git\Push\PushCommits;

final class PushCommitsTest extends \PHPUnit\Framework\TestCase
{
    use PushRepositoryFixture;
    public function testPushAndNoOpProtection(): void
    {
        $this->commit('added.txt', 'New commit');
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true);
        $result = (new PushCommits($this->repo))->run($this->remote, 'origin', 'main', $preview['head'], $preview['target']);
        self::assertSame($preview['head'], $result['head']);
        self::assertFalse((new ReadPushPreview($this->repo))->run($this->remote, 'origin')['canPush']);
        self::assertSame($preview['head'], trim($this->repo->runner->run(['--git-dir=' . $this->remote, 'rev-parse', 'refs/heads/main'])->stdout));
        $this->expectException(GitException::class);
        (new PushCommits($this->repo))->run($this->remote, 'origin', 'main', $preview['head'], $preview['head']);
    }
    public function testChangedLocalHeadRequiresNewPreview(): void
    {
        $this->commit('a.txt', 'One');
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true);
        $this->commit('b.txt', 'Two');
        $this->expectException(GitException::class);
        (new PushCommits($this->repo))->run($this->remote, 'origin', 'main', $preview['head'], $preview['target']);
    }
    public function testRemoteDivergenceIsRejectedWithoutChangingRemote(): void
    {
        $base = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $this->commit('local.txt', 'Local');
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true);
        $this->repo->runOrFail(['checkout', '-b', 'other', $base]);
        $this->commit('remote.txt', 'Remote');
        $remoteHead = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $this->repo->runOrFail(['push', 'origin', 'other:main']);
        $this->repo->runOrFail(['checkout', 'main']);
        self::assertTrue((new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true)['diverged']);
        try {
            (new PushCommits($this->repo))->run($this->remote, 'origin', 'main', $preview['head'], $preview['target']);
            self::fail('Push must be rejected');
        } catch (GitException $error) {
            self::assertStringContainsString('thay đổi', $error->getMessage());
        }
        self::assertSame($remoteHead, trim($this->repo->runner->run(['--git-dir=' . $this->remote, 'rev-parse', 'refs/heads/main'])->stdout));
    }
    public function testPushNewBranch(): void
    {
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'feature/test', true);
        (new PushCommits($this->repo))->run($this->remote, 'origin', 'feature/test', $preview['head'], '');
        self::assertSame($preview['head'], trim($this->repo->runner->run(['--git-dir=' . $this->remote, 'rev-parse', 'refs/heads/feature/test'])->stdout));
    }

    public function testEditOnlyLatestMessagePreservesTreeParentsAndStagedChanges(): void
    {
        $this->commit('first.txt', 'Earlier message');
        $parent = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $this->commit('latest.txt', 'Latest message');
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true);
        $tree = trim($this->repo->runOrFail(['rev-parse', 'HEAD^{tree}'])->stdout);
        file_put_contents($this->repo->path . '/staged.txt', 'Do not include');
        $this->repo->runOrFail(['add', 'staged.txt']);
        $index = $this->repo->runOrFail(['ls-files', '--stage'])->stdout;
        $result = (new PushCommits($this->repo))->run($this->remote, 'origin', 'main', $preview['head'], $preview['target'], [], "Edited latest\n\nBody");
        self::assertNotSame($preview['head'], $result['head']);
        self::assertSame("Edited latest\n\nBody", trim($this->repo->runOrFail(['show', '-s', '--format=%B', 'HEAD'])->stdout));
        self::assertSame($tree, trim($this->repo->runOrFail(['rev-parse', 'HEAD^{tree}'])->stdout));
        self::assertSame($parent, trim($this->repo->runOrFail(['rev-parse', 'HEAD^'])->stdout));
        self::assertSame($index, $this->repo->runOrFail(['ls-files', '--stage'])->stdout);
        self::assertSame($result['head'], trim($this->repo->runner->run(['--git-dir=' . $this->remote, 'rev-parse', 'main'])->stdout));
    }

    public function testUnchangedMessagePreservesCommitHash(): void
    {
        $this->commit('latest.txt', 'Keep message');
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true);
        $result = (new PushCommits($this->repo))->run($this->remote, 'origin', 'main', $preview['head'], $preview['target'], [], 'Keep message');
        self::assertSame($preview['head'], $result['head']);
    }

    public function testEmptyMessageDoesNotChangeHistory(): void
    {
        $this->commit('latest.txt', 'Keep message');
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true);
        try {
            (new PushCommits($this->repo))->run($this->remote, 'origin', 'main', $preview['head'], $preview['target'], [], '  ');
            self::fail('Empty message must be rejected');
        } catch (GitException $error) {
            self::assertStringContainsString('trống', $error->getMessage());
        }
        self::assertSame($preview['head'], trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout));
    }

    public function testRejectedPushReportsAmendedLocalCommit(): void
    {
        $this->commit('latest.txt', 'Original');
        $preview = (new ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true);
        file_put_contents($this->remote . '/hooks/pre-receive', "#!/bin/sh\nexit 1\n");
        chmod($this->remote . '/hooks/pre-receive', 0700);
        try {
            (new PushCommits($this->repo))->run($this->remote, 'origin', 'main', $preview['head'], $preview['target'], [], 'Edited');
            self::fail('Remote should reject');
        } catch (GitException $error) {
            self::assertStringContainsString('đã được sửa trên máy', $error->getMessage());
            self::assertStringContainsString('[remote rejected]', $error->stderr);
            self::assertStringContainsString('pre-receive hook declined', $error->stderr);
        }
        self::assertSame('Edited', trim($this->repo->runOrFail(['show', '-s', '--format=%B', 'HEAD'])->stdout));
        self::assertSame($preview['target'], trim($this->repo->runner->run(['--git-dir=' . $this->remote, 'rev-parse', 'main'])->stdout));
    }
}
