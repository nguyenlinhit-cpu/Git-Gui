<?php

declare(strict_types=1);
namespace Tests\GitHubLabels;
require_once __DIR__ . '/../GitHubIssues/IssueFixture.php';
use App\GitHub\Labels\CreateLabel;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class CreateLabelTest extends TestCase
{
    use \Tests\GitHubIssues\IssueFixture;
    public function testCreatesUnicodeNameWithValidatedColor(): void
    {
        $label = (new CreateLabel($this->access))->run('owner', 'repo', 'kiểm/thử', '#AABBCC', 'Description');
        self::assertSame('kiểm/thử', $label['name']);self::assertSame('aabbcc', $label['color']);self::assertFalse($label['archived']);
    }
    public function testDuplicateAndPermissionFailuresAreReported(): void
    {
        try {(new CreateLabel($this->access))->run('owner', 'repo', 'bug', 'abcdef', '');self::fail('Duplicate accepted');}
        catch (GitHubException $error) {self::assertSame(422, $error->status);}
        $this->metadata['permissions']['push'] = false;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(403);
        (new CreateLabel($this->access))->run('owner', 'repo', 'new', 'abcdef', '');
    }
}
