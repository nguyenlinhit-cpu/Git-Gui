<?php

declare(strict_types=1);
namespace Tests\GitHubCollaborators;
require_once __DIR__ . '/CollaboratorFixture.php';
use App\GitHub\Collaborators\CancelCollaboratorInvitation;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class CancelCollaboratorInvitationTest extends TestCase
{
    use CollaboratorFixture;
    public function testCancelsKnownAndUnlinkedInvitations(): void
    {
        $service = new CancelCollaboratorInvitation($this->collaborators);self::assertSame(['id' => 11], $service->run('owner', 'repo', 11));self::assertSame(['id' => 12], $service->run('owner', 'repo', 12));
        self::assertSame([], $this->invitations);self::assertSame('/repos/owner/repo/invitations/11', $this->writes[0]['path']);self::assertSame('DELETE', $this->writes[0]['method']);
    }
    public function testInvalidStaleOrUnauthorizedIdsNeverWrite(): void
    {
        $service = new CancelCollaboratorInvitation($this->collaborators);
        foreach ([0 => 400, 999 => 409] as $id => $status) {try {$service->run('owner', 'repo', $id);self::fail('Invalid cancellation');}catch (GitHubException $error) {self::assertSame($status, $error->status);}}
        $this->metadata['permissions']['admin'] = false;
        try {$service->run('owner', 'repo', 11);self::fail('Unauthorized cancellation');}catch (GitHubException $error) {self::assertSame(403, $error->status);}
        self::assertSame([], $this->writes);
    }
}
