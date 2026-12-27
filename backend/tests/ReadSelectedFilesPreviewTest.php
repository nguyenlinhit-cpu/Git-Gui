<?php

declare(strict_types=1);
namespace Tests;
require_once __DIR__ . '/ReadPushPreviewTest.php';

use App\Git\Push\ReadSelectedFilesPreview;
use PHPUnit\Framework\TestCase;

final class ReadSelectedFilesPreviewTest extends TestCase
{
    use PushRepositoryFixture;

    public function testOnlyNetCommittedChangesAreSelectableAndLatestMessageIsPreserved(): void
    {
        $base = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $this->commit('temporary.txt', 'Temporary');
        $this->repo->runOrFail(['rm', 'temporary.txt']);
        $this->repo->runOrFail(['commit', '-m', "Latest\n\nBody"]);
        file_put_contents($this->repo->path . '/staged.txt', 'not committed');
        $this->repo->runOrFail(['add', 'staged.txt']);
        $head = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $preview = (new ReadSelectedFilesPreview($this->repo))->run($head, $base);
        self::assertFalse($preview['canPush']);
        self::assertSame([], $preview['files']);
        self::assertSame("Latest\n\nBody", $preview['latestMessage']);
    }
    public function testUnrelatedHistoryListsSourceFilesWithoutConflicts(): void
    {
        $head = trim($this->repo->runOrFail(['rev-parse', 'HEAD'])->stdout);
        $tree = trim($this->repo->runOrFail(['mktree'])->stdout);
        $unrelated = trim($this->repo->runOrFail(['commit-tree', $tree, '-m', 'Unrelated root'])->stdout);
        $preview = (new ReadSelectedFilesPreview($this->repo))->run($head, $unrelated);
        self::assertTrue($preview['canPush']);
        self::assertSame(['base.txt'], $preview['files']);
        self::assertSame([], $preview['conflicts']);
    }
}
