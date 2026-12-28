<?php

declare(strict_types=1);
namespace Tests\GitHubDiscovery;
require_once __DIR__ . '/DiscoveryFixture.php';
use App\GitHub\Discovery\SearchGitHub;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class SearchGitHubTest extends TestCase
{
    use DiscoveryFixture;

    public function testMixedSuggestionsAndIncompleteSearch(): void
    {
        $this->responses['/search/users']['incomplete_results'] = true;
        $result = (new SearchGitHub($this->repository))->run('hello');
        self::assertSame('octocat/Hello-World', $result['repos'][0]['fullName']);
        self::assertSame('octocat', $result['users'][0]['login']);
        self::assertNull($result['target']);
        self::assertTrue($result['incomplete']);
        self::assertSame('hello in:name', $this->requests[0]['query']['q']);
        self::assertSame('hello in:login', $this->requests[1]['query']['q']);
        self::assertSame('6', $this->requests[0]['query']['per_page']);
    }

    public function testDirectLinksAvoidSearchAndReturnExactTargets(): void
    {
        $service = new SearchGitHub($this->repository);
        self::assertSame('repo', $service->run('https://github.com/octocat/Hello-World.git')['target']['kind']);
        self::assertSame('user', $service->run('@octocat')['target']['kind']);
        self::assertSame(['/repos/octocat/Hello-World', '/users/octocat'], array_column($this->requests, 'path'));
    }

    public function testEmptyAndMalformedResults(): void
    {
        $service = new SearchGitHub($this->repository);
        $this->responses['/search/users'] = $this->responses['/search/repositories'] = ['items' => []];
        self::assertSame([], $service->run('missing')['repos']);
        foreach ([[], ['items' => 'bad'], ['items' => [false]]] as $bad) {
            $this->responses['/search/users'] = $bad;
            try { $service->run('bad'); self::fail('Malformed suggestions accepted'); }
            catch (GitHubException $error) { self::assertSame(502, $error->status); }
        }
    }

    public function testMissingAndRateLimitedRequestsAreReported(): void
    {
        foreach ([404, 403] as $status) {
            $this->status = $status;
            try { (new SearchGitHub($this->repository))->run('octocat/Hello-World'); self::fail('Provider error ignored'); }
            catch (GitHubException $error) { self::assertSame($status, $error->status); }
        }
    }
}
