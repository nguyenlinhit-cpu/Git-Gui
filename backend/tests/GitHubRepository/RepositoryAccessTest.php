<?php

declare(strict_types=1);
namespace Tests\GitHubRepository;
require_once __DIR__ . '/../GitHubIssues/IssueFixture.php';
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class RepositoryAccessTest extends TestCase
{
    use \Tests\GitHubIssues\IssueFixture;
    public function testMissingSessionAndInvalidRepoNeverCallApi(): void
    {
        $this->store->clear();
        try {$this->access->open('owner', 'repo');self::fail('Must require login');}
        catch (GitHubException $error) {self::assertSame(401, $error->status);}
        self::assertSame([], $this->requests);
        try {$this->access->open('../owner', 'repo');self::fail('Invalid owner');}
        catch (GitHubException $error) {self::assertSame(400, $error->status);}
    }
    public function testArchivedRepoCannotMutateEvenForAuthor(): void
    {
        $this->metadata['archived'] = true;
        $scope = $this->access->open('owner', 'repo');
        self::assertFalse($scope['canWrite']);
        $this->expectException(GitHubException::class);$this->expectExceptionCode(403);
        $this->access->mutate($scope, 'issues', 'POST', ['title' => 'No']);
    }
}
