<?php

declare(strict_types=1);
namespace Tests\GitHubIssues;
require_once __DIR__ . '/IssueFixture.php';
use App\GitHub\Issues\GetIssueOptions;
use PHPUnit\Framework\TestCase;
final class GetIssueOptionsTest extends TestCase
{
    use IssueFixture;
    public function testRealRepoOptionsAndNoFabricatedTypesWhenUnsupported(): void
    {
        $service = new GetIssueOptions($this->repository);
        $data = $service->run('owner', 'repo');
        self::assertSame(['viewer', 'other'], $data['assignees']);self::assertCount(2, $data['labels']);self::assertTrue($data['typesSupported']);
        self::assertTrue($data['statusesSupported']);self::assertSame(['Draft', 'Backlog', 'Todo', 'In progress', 'In review'], $data['statuses']);
        $this->statusesAvailable = false;
        $this->typesAvailable = false;$this->metadata['permissions']['push'] = false;
        $data = $service->run('owner', 'repo');
        self::assertFalse($data['statusesSupported']);self::assertSame([], $data['statuses']);
        self::assertFalse($data['typesSupported']);self::assertSame([], $data['types']);self::assertFalse($data['canConfigure']);self::assertTrue($data['canCreate']);
    }
}
