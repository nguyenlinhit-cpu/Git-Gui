<?php

declare(strict_types=1);
namespace Tests\GitHubForks;
require_once __DIR__ . '/ForkFixture.php';
use App\GitHub\Forks\GetForkStatus;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class GetForkStatusTest extends TestCase
{
    use ForkFixture;
    public function testWaitsForRepositoryAndGitBranchThenReturnsReady(): void
    {
        $service = new GetForkStatus($this->forks);
        self::assertFalse($service->run('source', 'project', 'viewer', 'project', 20)['ready']);
        $this->targets['viewer/project'] = $this->target();
        self::assertFalse($service->run('source', 'project', 'viewer', 'project', 20)['ready']);
        $this->ready = true;
        self::assertTrue($service->run('source', 'project', 'viewer', 'project', 20)['ready']);
        self::assertSame([], $this->writes);
    }

    public function testWrongIdNetworkAndInvalidInputAreRejected(): void
    {
        $service = new GetForkStatus($this->forks);
        $this->targets['viewer/project'] = $this->target();
        try { $service->run('source', 'project', 'viewer', 'project', 21); self::fail('Replaced target accepted'); }
        catch (GitHubException $error) { self::assertSame(409, $error->status); }
        try { $service->run('source', 'project', 'viewer', 'project', 0); self::fail('Invalid ID accepted'); }
        catch (GitHubException $error) { self::assertSame(400, $error->status); }
        $this->targets['viewer/project']['parent']['id'] = 99;
        $this->targets['viewer/project']['source']['id'] = 99;
        try { $service->run('source', 'project', 'viewer', 'project', 20); self::fail('Unrelated fork accepted'); }
        catch (GitHubException $error) { self::assertSame(409, $error->status); }
    }

    public function testRefPermissionFailureIsReportedInsteadOfPendingForever(): void
    {
        $this->targets['viewer/project'] = $this->target();
        $this->failures['GET /repos/viewer/project/git/ref/heads/main'] = 403;
        $this->expectException(GitHubException::class); $this->expectExceptionCode(403);
        (new GetForkStatus($this->forks))->run('source', 'project', 'viewer', 'project', 20);
    }
}
