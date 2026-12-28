<?php

declare(strict_types=1);
namespace Tests\GitHubDiscovery;
require_once __DIR__ . '/DiscoveryFixture.php';
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\Request;
use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;

final class DiscoveryControllerTest extends TestCase
{
    use DiscoveryFixture;
    private function controller(array $query, string $method = 'GET'): ApiController
    {
        return new ApiController(new Request(['REQUEST_METHOD' => $method], $query), new PathGuard([$this->directory]), new GitLocator([]), new GitRunner('git'), $this->directory, githubDiscovery: $this->repository);
    }

    public function testRoutesAndReadOnlyRequests(): void
    {
        self::assertSame('githubDiscover', ApiController::ROUTES['/api/github/discover']);
        self::assertSame('githubProfile', ApiController::ROUTES['/api/github/profile']);
        self::assertSame('repo', $this->controller(['q' => 'octocat/Hello-World'])->githubDiscover()['target']['kind']);
        self::assertSame('octocat', $this->controller(['login' => 'octocat'])->githubProfile()['user']['login']);
        foreach (['githubDiscover', 'githubProfile'] as $method) {
            try { $this->controller([], 'POST')->$method(); self::fail('POST accepted'); }
            catch (HttpException $error) { self::assertSame(405, $error->status); }
        }
        foreach (['-1', '0.5', 'bad', '9999999'] as $page) {
            try { $this->controller(['login' => 'octocat', 'page' => $page])->githubProfile(); self::fail('Bad page accepted'); }
            catch (HttpException $error) { self::assertSame(400, $error->status); }
        }
    }
}
