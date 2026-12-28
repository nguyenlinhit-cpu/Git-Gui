<?php

declare(strict_types=1);
namespace Tests\GitHubCollaborators;
require_once __DIR__ . '/CollaboratorFixture.php';
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\Request;
use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;
final class CollaboratorControllerTest extends TestCase
{
    use CollaboratorFixture;
    private function controller(string $method, array $body = []): ApiController
    {
        return new ApiController(new Request(['REQUEST_METHOD' => $method], ['owner' => 'owner', 'repo' => 'repo'], json_encode($body + ['owner' => 'owner', 'repo' => 'repo'])), new PathGuard([$this->directory]), new GitLocator([]), new GitRunner('git'), $this->directory, githubRepositoryAccess: $this->access);
    }
    public function testRoutesListInviteRemoveAndCancel(): void
    {
        self::assertSame('githubCollaborators', ApiController::ROUTES['/api/github/collaborators']);self::assertSame('githubAddCollaborator', ApiController::ROUTES['/api/github/collaborators/add']);
        self::assertCount(3, $this->controller('GET')->githubCollaborators()['members']);
        self::assertSame('pending', $this->controller('POST', ['username' => 'new-user', 'permission' => 'admin'])->githubAddCollaborator()['collaborator']['state']);self::assertSame(['permission' => 'push'], $this->writes[0]['payload']);
        self::assertSame('other', $this->controller('POST', ['username' => 'other'])->githubRemoveCollaborator()['login']);self::assertSame(11, $this->controller('POST', ['id' => 11])->githubCancelCollaboratorInvitation()['id']);
    }
    public function testGetMutationsAndInvalidBodyTypesAreRejected(): void
    {
        foreach (['githubAddCollaborator', 'githubRemoveCollaborator', 'githubCancelCollaboratorInvitation'] as $method) {try {$this->controller('GET')->$method();self::fail('GET mutation accepted');}catch (HttpException $error) {self::assertSame(405, $error->status);}}
        foreach ([['id' => '11'], ['id' => true], ['id' => []], ['id' => 0]] as $body) {try {$this->controller('POST', $body)->githubCancelCollaboratorInvitation();self::fail('Invalid invitation ID accepted');}catch (HttpException $error) {self::assertSame(400, $error->status);}}
        try {$this->controller('POST', ['username' => []])->githubAddCollaborator();self::fail('Invalid username type accepted');}catch (HttpException $error) {self::assertSame(400, $error->status);}
        self::assertSame([], $this->writes);
    }
}
