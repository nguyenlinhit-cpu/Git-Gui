<?php

declare(strict_types=1);
namespace Tests\GitHubForks;
require_once __DIR__ . '/ForkFixture.php';
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\Request;
use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;

final class ForkControllerTest extends TestCase
{
    use ForkFixture;
    private function controller(string $method, array $values = []): ApiController
    {
        $values += ['owner' => 'source', 'repo' => 'project'];
        return new ApiController(new Request(['REQUEST_METHOD' => $method], $values, json_encode($values)), new PathGuard([$this->directory]), new GitLocator([]), new GitRunner('git'), $this->directory, githubForks: $this->forks);
    }

    public function testRoutesReadCreateAndPoll(): void
    {
        self::assertSame('githubCreateFork', ApiController::ROUTES['/api/github/forks/create']);
        self::assertSame('viewer', $this->controller('GET')->githubForkOptions()['owners'][0]['login']);
        $created = $this->controller('POST', ['destination' => 'viewer', 'name' => 'copy', 'description' => 'Original', 'defaultBranchOnly' => true])->githubCreateFork();
        self::assertSame(20, $created['repository']['id']);
        self::assertFalse($this->controller('GET', ['destination' => 'viewer', 'name' => 'copy', 'id' => '20'])->githubForkStatus()['ready']);
    }

    public function testWrongMethodsAndInvalidBodyOrIdsNeverMutate(): void
    {
        foreach (['githubForkOptions' => 'POST', 'githubCreateFork' => 'GET', 'githubForkStatus' => 'POST'] as $action => $method) {
            try { $this->controller($method)->$action(); self::fail('Wrong HTTP method accepted'); }
            catch (HttpException $error) { self::assertSame(405, $error->status); }
        }
        foreach (['name' => [], 'description' => false, 'defaultBranchOnly' => []] as $key => $value) {
            try { $this->controller('POST', [$key => $value] + ['destination' => 'viewer', 'name' => 'copy'])->githubCreateFork(); self::fail('Invalid body accepted'); }
            catch (HttpException $error) { self::assertSame(400, $error->status); }
        }
        try { $this->controller('GET', ['id' => '../id'])->githubForkStatus(); self::fail('Invalid ID accepted'); }
        catch (HttpException $error) { self::assertSame(400, $error->status); }
        self::assertSame([], $this->writes);
    }
}
