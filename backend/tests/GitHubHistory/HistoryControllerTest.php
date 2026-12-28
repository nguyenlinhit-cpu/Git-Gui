<?php

declare(strict_types=1);
namespace Tests\GitHubHistory;
require_once __DIR__ . '/HistoryFixture.php';
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\Request;
use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;
final class HistoryControllerTest extends TestCase
{
    use HistoryFixture;
    private function controller(string $method, array $query = []): ApiController
    {
        return new ApiController(new Request(['REQUEST_METHOD' => $method], $query + ['owner' => 'owner', 'repo' => 'repo']), new PathGuard([$this->directory]), new GitLocator([]), new GitRunner('git'), $this->directory, githubRepositoryAccess: $this->access);
    }
    public function testRoutesAndDataUseAuthenticatedReadOnlyServices(): void
    {
        self::assertSame('githubHistoryOptions', ApiController::ROUTES['/api/github/history-options']);
        self::assertSame('githubCommit', ApiController::ROUTES['/api/github/commit']);
        self::assertSame('githubCommitChecks', ApiController::ROUTES['/api/github/commit-checks']);
        self::assertSame(['viewer', 'other'], $this->controller('GET')->githubHistoryOptions()['authors']);
        $data = $this->controller('GET', ['ref' => 'main', 'author' => 'other', 'since' => '2026-12-01T00:00:00Z'])->githubCommits();
        self::assertTrue($data['items'][0]['verified']);self::assertSame('other', end($this->historyRequests)['query']['author']);self::assertSame('2026-12-01T00:00:00Z', end($this->historyRequests)['query']['since']);
        self::assertSame($this->historyCommit['sha'], $this->controller('GET', ['sha' => $this->historyCommit['sha']])->githubCommit()['commit']['sha']);
        self::assertSame('none', $this->controller('GET', ['sha' => $this->historyCommit['sha']])->githubCommitChecks()['state']);
    }
    public function testMutationMethodsAreRejectedBeforeApi(): void
    {
        foreach (['githubCommits', 'githubHistoryOptions', 'githubCommit', 'githubCommitChecks'] as $method) {
            try {$this->controller('POST')->$method();self::fail('POST history accepted');}
            catch (HttpException $error) {self::assertSame(405, $error->status);}
        }
        self::assertSame([], $this->historyRequests);
    }
}
