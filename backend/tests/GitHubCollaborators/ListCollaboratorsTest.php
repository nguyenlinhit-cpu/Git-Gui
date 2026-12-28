<?php

declare(strict_types=1);
namespace Tests\GitHubCollaborators;
require_once __DIR__ . '/CollaboratorFixture.php';
use App\GitHub\Collaborators\ListCollaborators;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class ListCollaboratorsTest extends TestCase
{
    use CollaboratorFixture;
    public function testListsMembersAndInvitationsWithoutSecrets(): void
    {
        $data = (new ListCollaborators($this->collaborators))->run('owner', 'repo');
        self::assertCount(3, $data['members']);self::assertCount(2, $data['invitations']);self::assertSame('Write', $data['members'][2]['role']);
        self::assertFalse($data['members'][0]['canRemove']);self::assertFalse($data['members'][1]['canRemove']);self::assertTrue($data['members'][2]['canRemove']);
        self::assertSame('', $data['invitations'][1]['login']);self::assertStringNotContainsString('test-token', json_encode($data));
    }
    public function testPaginationAndArchivedReadOnly(): void
    {
        $this->members = array_fill(0, 101, ['login' => 'other', 'role_name' => 'write']);$this->metadata['archived'] = true;
        $data = (new ListCollaborators($this->collaborators))->run('owner', 'repo');
        self::assertCount(101, $data['members']);self::assertTrue($data['archived']);self::assertFalse($data['canManage']);self::assertFalse($data['members'][0]['canRemove']);
    }
    public function testNonAdminAndMalformedDataAreRejected(): void
    {
        $service = new ListCollaborators($this->collaborators);
        foreach ([false, 'true'] as $admin) {$this->metadata['permissions']['admin'] = $admin;try {$service->run('owner', 'repo');self::fail('Non-admin accepted');}catch (GitHubException $error) {self::assertSame(403, $error->status);}}
        $this->metadata['permissions']['admin'] = true;$this->overrides['collaborators'] = [[]];
        $this->expectException(GitHubException::class);$this->expectExceptionCode(502);$service->run('owner', 'repo');
    }
}
