<?php

declare(strict_types=1);
namespace Tests\GitHubLabels;
require_once __DIR__ . '/../GitHubIssues/IssueFixture.php';
use App\GitHub\Labels\DeleteLabel;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class DeleteLabelTest extends TestCase
{
    use \Tests\GitHubIssues\IssueFixture;
    public function testDeletesOnlySpecifiedLabel(): void
    {
        self::assertSame(['name' => 'bug'], (new DeleteLabel($this->access))->run('owner', 'repo', 'bug'));
        self::assertArrayNotHasKey('bug', $this->labels);self::assertArrayHasKey('old', $this->labels);self::assertSame('DELETE', $this->writes[0]['method']);
    }
    public function testReadOnlyCannotDelete(): void
    {
        $this->metadata['permissions']['push'] = false;
        try {(new DeleteLabel($this->access))->run('owner', 'repo', 'bug');self::fail('Permission denied');}
        catch (GitHubException $error) {self::assertSame(403, $error->status);}
        self::assertSame([], $this->writes);
    }
}
