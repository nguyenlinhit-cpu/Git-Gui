<?php

declare(strict_types=1);
namespace Tests\GitHubLabels;
require_once __DIR__ . '/../GitHubIssues/IssueFixture.php';
use App\GitHub\Labels\UpdateLabel;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class UpdateLabelTest extends TestCase
{
    use \Tests\GitHubIssues\IssueFixture;
    public function testRenameColorDescriptionAndArchive(): void
    {
        $result = (new UpdateLabel($this->access))->run('owner', 'repo', 'bug', 'renamed/label', '123abc', 'Edited', true);
        self::assertSame('renamed/label', $result['name']);self::assertTrue($result['archived']);
        self::assertSame('PATCH', $this->writes[0]['method']);
        self::assertSame('bug', rawurldecode(basename($this->writes[0]['path'])));
        self::assertFalse((new UpdateLabel($this->access))->run('owner', 'repo', 'renamed/label', 'renamed/label', '123abc', 'Edited', false)['archived']);
        self::assertStringContainsString('renamed%2Flabel', $this->writes[1]['path']);
    }
    public function testMissingLabelIsReported(): void
    {
        $this->expectException(GitHubException::class);$this->expectExceptionCode(404);
        (new UpdateLabel($this->access))->run('owner', 'repo', 'missing', 'new', '123abc', '', false);
    }
}
