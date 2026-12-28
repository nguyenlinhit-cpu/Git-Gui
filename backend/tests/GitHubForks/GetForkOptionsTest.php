<?php

declare(strict_types=1);
namespace Tests\GitHubForks;
require_once __DIR__ . '/ForkFixture.php';
use App\GitHub\Forks\GetForkOptions;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class GetForkOptionsTest extends TestCase
{
    use ForkFixture;
    public function testUsesActualViewerAndActiveOrganizationsWithoutSourceWritePermission(): void
    {
        $result = (new GetForkOptions($this->forks))->run('source', 'project');
        self::assertSame(['viewer', 'team'], array_column($result['owners'], 'login'));
        self::assertSame('main', $result['source']['defaultBranch']);
        self::assertFalse($result['source']['private']);
        self::assertSame([], $this->writes);
        self::assertStringNotContainsString('test-token', json_encode($result));
        $this->source['archived'] = true;
        self::assertCount(2, (new GetForkOptions($this->forks))->run('source', 'project')['owners']);
    }

    public function testMembershipPaginationAndReadableWarningForMissingOrgScope(): void
    {
        $this->memberships = array_fill(0, 101, ['state' => 'active', 'organization' => ['login' => 'team']]);
        self::assertCount(102, (new GetForkOptions($this->forks))->run('source', 'project')['owners']);
        self::assertSame('2', $this->requests[3]['query']['page']);
        $this->failures['GET /user/memberships/orgs'] = 403;
        $result = (new GetForkOptions($this->forks))->run('source', 'project');
        self::assertSame(['viewer'], array_column($result['owners'], 'login'));
        self::assertStringContainsString('tài khoản cá nhân', $result['warning']);
    }

    public function testProviderFailureIsNotHidden(): void
    {
        $this->failures['GET /user/memberships/orgs'] = 500;
        $this->expectException(GitHubException::class);
        $this->expectExceptionCode(502);
        (new GetForkOptions($this->forks))->run('source', 'project');
    }
}
