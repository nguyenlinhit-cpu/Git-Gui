<?php

declare(strict_types=1);
namespace Tests\GitHubForks;
require_once __DIR__ . '/ForkFixture.php';
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class ForkRepositoryTest extends TestCase
{
    use ForkFixture;
    public function testMissingAuthAndInvalidSourceNeverCallProvider(): void
    {
        $this->store->clear();
        try { $this->forks->open('source', 'project'); self::fail('Unauthenticated fork accepted'); }
        catch (GitHubException $error) { self::assertSame(401, $error->status); }
        try { $this->forks->open('../source', 'project'); self::fail('Invalid source accepted'); }
        catch (GitHubException $error) { self::assertSame(400, $error->status); }
        self::assertSame([], $this->requests);
    }

    public function testActualSourceOwnerAndPrivateForkPolicyAreEnforced(): void
    {
        $this->viewer = 'SOURCE';
        try { $this->forks->open('source', 'project'); self::fail('Own repo fork accepted'); }
        catch (GitHubException $error) { self::assertSame(403, $error->status); }
        $this->viewer = 'viewer'; $this->source['private'] = true; $this->source['allow_forking'] = false;
        try { $this->forks->open('source', 'project'); self::fail('Private fork policy ignored'); }
        catch (GitHubException $error) { self::assertSame(403, $error->status); }
        $this->source['private'] = false; $this->source['disabled'] = true;
        try { $this->forks->open('source', 'project'); self::fail('Disabled repo accepted'); }
        catch (GitHubException $error) { self::assertSame(403, $error->status); }
        self::assertSame([], $this->writes);
    }

    public function testMalformedSourceAndViewerAreRejected(): void
    {
        unset($this->source['id']);
        try { $this->forks->open('source', 'project'); self::fail('Missing source identity accepted'); }
        catch (GitHubException $error) { self::assertSame(502, $error->status); }
        $this->source['id'] = 10; $this->source['description'] = [];
        try { $this->forks->open('source', 'project'); self::fail('Invalid description accepted'); }
        catch (GitHubException $error) { self::assertSame(502, $error->status); }
        $this->source['description'] = ''; $this->viewer = '';
        try { $this->forks->open('source', 'project'); self::fail('Missing viewer accepted'); }
        catch (GitHubException $error) { self::assertSame(502, $error->status); }
    }
}
