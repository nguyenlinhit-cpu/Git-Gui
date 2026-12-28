<?php

declare(strict_types=1);
namespace Tests\GitHubForks;
require_once __DIR__ . '/ForkFixture.php';
use App\GitHub\Forks\CreateFork;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class CreateForkTest extends TestCase
{
    use ForkFixture;
    public function testCreatesPersonalOrOrganizationForkWithCorrectBranchChoiceAndDescription(): void
    {
        $service = new CreateFork($this->forks);
        $result = $service->run('source', 'project', 'VIEWER', 'copy', 'Edited', true);
        self::assertSame('viewer', $result['repository']['owner']);
        self::assertFalse($result['existing']);
        self::assertSame(['name' => 'copy', 'default_branch_only' => true], $this->writes[0]['payload']);
        self::assertSame('PATCH', $this->writes[1]['method']);
        self::assertSame('Edited', $this->targets['viewer/copy']['description']);
        $result = $service->run('source', 'project', 'team', 'copy', 'Original', false);
        self::assertSame('team', $result['repository']['owner']);
        self::assertSame(['name' => 'copy', 'default_branch_only' => false, 'organization' => 'team'], $this->writes[2]['payload']);
        self::assertCount(3, $this->writes);
    }

    public function testExistingForkIsOpenedWithoutCreatingOrChangingItsDescription(): void
    {
        $this->targets['viewer/project'] = $this->target();
        $result = (new CreateFork($this->forks))->run('source', 'project', 'viewer', 'project', 'Do not replace', true);
        self::assertTrue($result['existing']);
        self::assertSame([], $this->writes);
        self::assertSame('Original', $this->targets['viewer/project']['description']);
    }

    public function testConflictingRepoOrUnrelatedNetworkNeverMutates(): void
    {
        $service = new CreateFork($this->forks);
        foreach ([$this->target() + [], array_replace($this->target(), ['fork' => false])] as $raw) {
            $raw['source']['id'] = 90; $raw['parent']['id'] = 91;
            $this->targets['viewer/project'] = $raw;
            try { $service->run('source', 'project', 'viewer', 'project', '', true); self::fail('Conflict accepted'); }
            catch (GitHubException $error) { self::assertSame(409, $error->status); }
        }
        self::assertSame([], $this->writes);
    }

    public function testInvalidDestinationOrLostMembershipNeverCreates(): void
    {
        $service = new CreateFork($this->forks);
        foreach (['someone', 'pending', 'source'] as $destination) {
            try { $service->run('source', 'project', $destination, 'copy', '', true); self::fail('Unapproved destination accepted'); }
            catch (GitHubException $error) { self::assertSame(403, $error->status); }
        }
        $this->memberships = [];
        try { $service->run('source', 'project', 'team', 'copy', '', true); self::fail('Removed member accepted'); }
        catch (GitHubException $error) { self::assertSame(403, $error->status); }
        self::assertSame([], $this->writes);
    }

    public function testDescriptionFailureReportsCreatedForkAndRetryDoesNotCreateAgain(): void
    {
        $this->failures['PATCH /repos/viewer/copy'] = 403;
        $service = new CreateFork($this->forks);
        $result = $service->run('source', 'project', 'viewer', 'copy', 'Edited', true);
        self::assertStringContainsString('Fork đã được tạo', $result['warning']);
        self::assertSame('copy', $result['repository']['name']);
        self::assertTrue($service->run('source', 'project', 'viewer', 'copy', 'Edited', true)['existing']);
        self::assertCount(2, $this->writes);
    }

    public function testRejectedCreateAndMismatchedProviderResponseAreVisibleAndNeverPatch(): void
    {
        $service = new CreateFork($this->forks);
        $this->failures['POST /repos/source/project/forks'] = 422;
        try { $service->run('source', 'project', 'viewer', 'copy', 'Edited', true); self::fail('Provider rejection ignored'); }
        catch (GitHubException $error) { self::assertSame(422, $error->status); }
        unset($this->failures['POST /repos/source/project/forks']);
        $this->overrides['POST /repos/source/project/forks'] = $this->target('unrelated', 'copy');
        try { $service->run('source', 'project', 'viewer', 'copy', 'Edited', true); self::fail('Malformed provider response accepted'); }
        catch (GitHubException $error) { self::assertContains($error->status, [409, 502]); }
        self::assertSame(['POST', 'POST'], array_column($this->writes, 'method'));
    }
}
