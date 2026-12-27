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
}
