<?php

declare(strict_types=1);
namespace Tests\GitHubDiscovery;
require_once __DIR__ . '/DiscoveryFixture.php';
use App\GitHub\Discovery\GetProfile;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class GetProfileTest extends TestCase
{
    use DiscoveryFixture;

    public function testProfileUsesPublicFieldsAndPaginatedOwnedRepos(): void
    {
        $this->responses['/users/octocat/repos'] = array_fill(0, 30, $this->repo());
        $service = new GetProfile($this->repository);
        $result = $service->run('octocat');
        self::assertSame('<script>name</script>', $result['user']['name']);
        self::assertSame('', $result['user']['email']);
        self::assertSame(42, $result['user']['followers']);
        self::assertCount(30, $result['repos']);
        self::assertSame(2, $result['nextPage']);
        self::assertSame(['type' => 'owner', 'sort' => 'updated', 'direction' => 'desc', 'per_page' => '30', 'page' => '1'], $this->requests[1]['query']);
        $this->responses['/users/octocat/repos'] = [];
        self::assertNull($service->run('octocat', 2)['nextPage']);
        self::assertSame('2', $this->requests[3]['query']['page']);
        self::assertStringNotContainsString('test-token', json_encode($result));
    }

    public function testOrganizationUsesPublicOrgEndpoint(): void
    {
        $this->responses['/users/octocat']['type'] = 'Organization';
        $this->responses['/orgs/octocat/repos'] = [];
        $result = (new GetProfile($this->repository))->run('octocat');
        self::assertSame('Organization', $result['user']['type']);
        self::assertSame('/orgs/octocat/repos', $this->requests[1]['path']);
        self::assertSame('public', $this->requests[1]['query']['type']);
    }

    public function testInvalidInputAndMalformedDataAreRejected(): void
    {
        $service = new GetProfile($this->repository);
        foreach ([['../bad', 1], ['octocat', 0], ['octocat', 10001]] as [$login, $page]) {
            try { $service->run($login, $page); self::fail('Invalid profile query accepted'); }
            catch (GitHubException $error) { self::assertSame(400, $error->status); }
        }
        self::assertSame([], $this->requests);
        foreach ([['message' => 'not a list'], [false]] as $raw) {
            $this->responses['/users/octocat/repos'] = $raw;
            try { $service->run('octocat'); self::fail('Malformed repos accepted'); }
            catch (GitHubException $error) { self::assertSame(502, $error->status); }
        }
    }
}
