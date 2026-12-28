<?php

declare(strict_types=1);
namespace Tests\GitHubCollaborators;
require_once __DIR__ . '/CollaboratorFixture.php';
use App\GitHub\Collaborators\AddCollaborator;
use App\GitHub\Collaborators\CancelCollaboratorInvitation;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class CollaboratorRepositoryTest extends TestCase
{
    use CollaboratorFixture;
    public function testAuthenticationAndRepoValidationAreRequired(): void
    {
        $this->store->clear();try {$this->collaborators->open('owner', 'repo');self::fail('Missing session accepted');}catch (GitHubException $error) {self::assertSame(401, $error->status);}
        try {$this->collaborators->open('../owner', 'repo');self::fail('Invalid repo accepted');}catch (GitHubException $error) {self::assertSame(400, $error->status);}
        self::assertSame([], $this->requests);
    }
    public function testMalformedMembershipMustNotLeadToInvite(): void
    {
        foreach ([['collaborators' => [[]]], ['invitations' => [['id' => '1']]], ['invitations' => [['id' => 1, 'invitee' => 42]]]] as $override) {
            $this->overrides = $override;
            try {(new AddCollaborator($this->collaborators))->run('owner', 'repo', 'new-user');self::fail('Malformed membership ignored');}catch (GitHubException $error) {self::assertSame(502, $error->status);}
        }
        self::assertSame([], $this->writes);
    }
    public function testArchivedInvitationCannotBeCanceled(): void
    {
        $this->metadata['archived'] = true;
        try {(new CancelCollaboratorInvitation($this->collaborators))->run('owner', 'repo', 11);self::fail('Archived mutation accepted');}catch (GitHubException $error) {self::assertSame(403, $error->status);}
        self::assertSame([], $this->writes);
    }
}
