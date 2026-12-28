<?php

declare(strict_types=1);
namespace Tests\GitHubCollaborators;
require_once __DIR__ . '/CollaboratorFixture.php';
use App\GitHub\Collaborators\AddCollaborator;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class AddCollaboratorTest extends TestCase
{
    use CollaboratorFixture;
    public function testInvitesWithWriteAndHandlesImmediateAddition(): void
    {
        $service = new AddCollaborator($this->collaborators);$result = $service->run('owner', 'repo', ' @New-User ');
        self::assertSame(['login' => 'New-User', 'state' => 'pending'], $result);self::assertSame('PUT', $this->writes[0]['method']);self::assertSame(['permission' => 'push'], $this->writes[0]['payload']);
        $this->addActive = true;self::assertSame('active', $service->run('owner', 'repo', 'another')['state']);
    }
    public function testInvalidExistingPendingAndProtectedUsersNeverWrite(): void
    {
        $service = new AddCollaborator($this->collaborators);
        foreach (['', '../bad', 'bad user', 'user@example.com', '@@bad'] as $name) {try {$service->run('owner', 'repo', $name);self::fail('Invalid user accepted');}catch (GitHubException $error) {self::assertSame(400, $error->status);}}
        foreach (['OWNER', 'VIEWER', 'Other', 'PENDING-user'] as $name) {try {$service->run('owner', 'repo', $name);self::fail('Existing or protected user accepted');}catch (GitHubException $error) {self::assertContains($error->status, [403, 409]);}}
        self::assertSame([], $this->writes);
    }
    public function testRechecksAdminAndArchivedPermissions(): void
    {
        $service = new AddCollaborator($this->collaborators);
        foreach ([[false, false], [true, true]] as [$admin, $archived]) {$this->metadata['permissions']['admin'] = $admin;$this->metadata['archived'] = $archived;try {$service->run('owner', 'repo', 'new-user');self::fail('Unauthorized invite');}catch (GitHubException $error) {self::assertSame(403, $error->status);}}
        self::assertSame([], $this->writes);
    }
    public function testUnknownResponseDoesNotLeadToDuplicateInvitation(): void
    {
        $service = new AddCollaborator($this->collaborators);$this->badInvitation = true;
        try {$service->run('owner', 'repo', 'new-user');self::fail('Malformed response accepted');}catch (GitHubException $error) {self::assertSame(502, $error->status);}
        try {$service->run('owner', 'repo', 'new-user');self::fail('Duplicate invite sent');}catch (GitHubException $error) {self::assertSame(409, $error->status);}
        self::assertCount(1, $this->writes);
    }
    public function testProviderRejectionIsReported(): void
    {
        $this->failure = 422;$this->expectException(GitHubException::class);$this->expectExceptionCode(422);
        (new AddCollaborator($this->collaborators))->run('owner', 'repo', 'new-user');
    }
}
