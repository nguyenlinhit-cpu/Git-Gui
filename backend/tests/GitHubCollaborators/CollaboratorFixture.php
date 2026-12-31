<?php

declare(strict_types=1);
namespace Tests\GitHubCollaborators;
require_once __DIR__ . '/../GitHubIssues/IssueFixture.php';
use App\GitHub\Collaborators\CollaboratorRepository;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Repository\RepositoryAccess;
use Tests\GitHubIssues\IssueFixture;

trait CollaboratorFixture
{
    use IssueFixture { setUp as private setUpSession; }
    private CollaboratorRepository $collaborators;
    private array $members;
    private array $invitations;
    private array $overrides = [];
    private bool $addActive = false;
    private bool $badInvitation = false;

    protected function setUp(): void
    {
        $this->setUpSession();$this->metadata['permissions']['admin'] = true;
        $this->members = [['login' => 'owner', 'role_name' => 'admin'], ['login' => 'viewer', 'permissions' => ['admin' => true]], ['login' => 'other', 'permissions' => ['push' => true]]];
        $this->invitations = [['id' => 11, 'invitee' => ['login' => 'pending-user'], 'permissions' => 'write'], ['id' => 12, 'invitee' => null]];
        $client = new GitHubApiClient(function (string $url, array $headers, string $method, ?string $body): array {
            self::assertContains('Authorization: Bearer test-token', $headers);$path = parse_url($url, PHP_URL_PATH);parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            $payload = $body === null ? null : json_decode($body, true);
            $this->requests[] = ['path' => $path, 'method' => $method, 'query' => $query, 'payload' => $payload];
            if ($method !== 'GET') {$this->writes[] = end($this->requests);if ($this->failure) return $this->response(['message' => 'Operation refused'], $this->failure);}
            if ($path === '/repos/owner/repo' && $method === 'GET') return $this->response($this->metadata);
            $suffix = substr($path, strlen('/repos/owner/repo/'));
            if (isset($this->overrides[$suffix])) return $this->response($this->overrides[$suffix]);
            if ($suffix === 'collaborators' && $method === 'GET') {self::assertSame('direct', $query['affiliation']);return $this->response(array_slice($this->members, (((int) $query['page']) - 1) * 100, 100));}
            if ($suffix === 'invitations' && $method === 'GET') return $this->response(array_slice($this->invitations, (((int) $query['page']) - 1) * 100, 100));
            if (str_starts_with($suffix, 'collaborators/')) {
                $login = rawurldecode(substr($suffix, strlen('collaborators/')));
                if ($method === 'PUT') {
                    self::assertSame(['permission' => 'push'], $payload);
                    if ($this->addActive) {$this->members[] = ['login' => $login, 'role_name' => 'write'];return ['status' => 204, 'body' => ''];}
                    $invitation = ['id' => 100 + count($this->invitations), 'invitee' => ['login' => $login], 'permissions' => 'write'];$this->invitations[] = $invitation;
                    return $this->response($this->badInvitation ? [] : $invitation, 201);
                }
                if ($method === 'DELETE') {$this->members = array_values(array_filter($this->members, static fn ($member) => strcasecmp($member['login'], $login) !== 0));return ['status' => 204, 'body' => ''];}
            }
            if (str_starts_with($suffix, 'invitations/') && $method === 'DELETE') {$id = (int) substr($suffix, strlen('invitations/'));$this->invitations = array_values(array_filter($this->invitations, static fn ($item) => $item['id'] !== $id));return ['status' => 204, 'body' => ''];}
            self::fail('Unexpected collaborator request: ' . $method . ' ' . $path);
        });
        $this->access = new RepositoryAccess($client, $this->store);$this->collaborators = new CollaboratorRepository($this->access);$this->requests = [];$this->writes = [];
    }
}
