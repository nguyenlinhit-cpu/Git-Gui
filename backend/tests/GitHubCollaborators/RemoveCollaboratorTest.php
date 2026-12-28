<?php

declare(strict_types=1);
namespace Tests\GitHubCollaborators;
require_once __DIR__ . '/CollaboratorFixture.php';
use App\GitHub\Collaborators\RemoveCollaborator;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class RemoveCollaboratorTest extends TestCase
{
    use CollaboratorFixture;
    public function testRemovesCorrectMemberUsingDelete(): void
    {
        self::assertSame(['login' => 'other'], (new RemoveCollaborator($this->collaborators))->run('owner', 'repo', 'OTHER'));
        self::assertSame('DELETE', $this->writes[0]['method']);self::assertSame('/repos/owner/repo/collaborators/other', $this->writes[0]['path']);self::assertCount(2, $this->members);
    }
    public function testOwnerSelfMissingAndInvalidNamesNeverWrite(): void
    {
        foreach (['OWNER' => 403, 'viewer' => 403, 'missing' => 404, '../bad' => 400] as $name => $status) {try {(new RemoveCollaborator($this->collaborators))->run('owner', 'repo', $name);self::fail('Invalid removal accepted');}catch (GitHubException $error) {self::assertSame($status, $error->status);}}
        self::assertSame([], $this->writes);
    }
    public function testPermissionLossAndApiFailureDoNotRemoveMember(): void
    {
        $service = new RemoveCollaborator($this->collaborators);$this->metadata['permissions']['admin'] = false;
        try {$service->run('owner', 'repo', 'other');self::fail('Non-admin removal');}catch (GitHubException $error) {self::assertSame(403, $error->status);}
        self::assertSame([], $this->writes);$this->metadata['permissions']['admin'] = true;$this->failure = 403;
        try {$service->run('owner', 'repo', 'other');self::fail('Provider failure ignored');}catch (GitHubException $error) {self::assertSame(403, $error->status);}
        self::assertCount(3, $this->members);
    }
}
