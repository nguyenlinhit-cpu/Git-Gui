<?php

declare(strict_types=1);
namespace Tests\GitHubBranches;
require_once __DIR__ . '/BranchFixture.php';

use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Http\ApiController;
use App\Http\Request;
use App\Http\HttpException;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;

final class BranchControllerTest extends TestCase
{
    use BranchFixture;
    private function controller(string $method, string $action, array $payload = []): ApiController
    {
        return new ApiController(new Request(['REQUEST_METHOD' => $method, 'REQUEST_URI' => '/api/github/branches/' . $action], ['owner' => 'owner', 'repo' => 'repo'], json_encode($payload)),
            new PathGuard([$this->directory]), new GitLocator([]), new GitRunner('git'), $this->directory,
            githubBranchRepository: $this->repository());
    }
    public function testRoutesAndControllersUseTheSelectedRepositoryAndDirection(): void
    {
        self::assertSame('githubBranches', ApiController::ROUTES['/api/github/branches']);
        self::assertCount(2, $this->controller('GET', '')->githubBranches()['branches']);
        $base = ['owner' => 'owner', 'repo' => 'repo'];
        $created = $this->controller('POST', 'create', $base + ['name' => 'new/name', 'source' => 'main'])->githubCreateBranch();
        self::assertSame('new/name', $created['branch']['name']);
        $merged = $this->controller('POST', 'merge', $base + ['source' => 'new/name', 'target' => 'main'])->githubMergeBranches();
        self::assertSame('main', $merged['branch']['target']);
        $renamed = $this->controller('POST', 'rename', $base + ['name' => 'new/name', 'newName' => 'renamed/name'])->githubRenameBranch();
        self::assertSame('renamed/name', $renamed['branch']['name']);
        $deleted = $this->controller('POST', 'delete', $base + ['name' => 'renamed/name'])->githubDeleteBranch();
        self::assertSame('main', $deleted['branch']['defaultBranch']);
    }
    public function testMutationMethodsRejectGetAndWrongBodyTypes(): void
    {
        foreach (['githubCreateBranch', 'githubMergeBranches', 'githubRenameBranch', 'githubDeleteBranch', 'githubSetDefaultBranch'] as $action) {
            try { $this->controller('GET', '')->$action(); self::fail('GET must be rejected'); }
            catch (HttpException $error) { self::assertSame(405, $error->status); }
        }
        try {
            $this->controller('POST', 'create', ['owner' => 'owner', 'repo' => 'repo', 'name' => ['invalid'], 'source' => 'main'])->githubCreateBranch();
            self::fail('Invalid input must be rejected');
        } catch (HttpException $error) { self::assertSame(400, $error->status); }
        self::assertSame([], $this->writes);
    }
    public function testSetDefaultBranchUsesPostRoute(): void
    {
        self::assertSame('githubSetDefaultBranch', ApiController::ROUTES['/api/github/branches/default']);
        $result = $this->controller('POST', 'default', ['owner' => 'owner', 'repo' => 'repo', 'name' => 'feature/Trí'])->githubSetDefaultBranch();
        self::assertSame('feature/Trí', $result['branch']['name']);
        self::assertSame('PATCH', $this->writes[0]['method']);
    }
}
