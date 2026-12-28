<?php

declare(strict_types=1);
namespace Tests\GitHubDiscovery;
use App\GitHub\Discovery\ParseSearch;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class ParseSearchTest extends TestCase
{
    public function testParsesRepoAndUserLinksWithoutFollowingExternalHosts(): void
    {
        $parser = new ParseSearch();
        foreach (['octocat/Hello-World', 'https://github.com/octocat/Hello-World.git', 'github.com/octocat/Hello-World/', 'https://www.github.com/octocat/Hello-World?tab=readme#top'] as $input) self::assertSame(['kind' => 'repo', 'owner' => 'octocat', 'repo' => 'Hello-World'], $parser->run($input));
        foreach (['@octocat', 'https://github.com/octocat/', 'github.com/octocat?tab=repositories'] as $input) self::assertSame(['kind' => 'user', 'login' => 'octocat'], $parser->run($input));
        foreach (['octocat', 'Hello-World', 'git gui'] as $input) self::assertSame(['kind' => 'search', 'query' => $input], $parser->run($input));
    }

    public function testRejectsInvalidUrlsTraversalAndInjectedQualifiers(): void
    {
        $parser = new ParseSearch();
        foreach (['', "bad\nname", 'https://evil.test/octocat/repo', 'https://github.com.evil.test/a/b', 'https://github.com@evil.test/a/b', 'https://name@github.com/a/b', 'https://github.com:443/a/b', 'https://github.com/', '../repo', 'a/..', 'a/%2e%2e', 'a/b/tree/main', '@@bad', '@bad_name', 'repo user:other', str_repeat('a', 251)] as $input) {
            try { $parser->run($input); self::fail('Accepted invalid query: ' . $input); }
            catch (GitHubException $error) { self::assertSame(400, $error->status); }
        }
    }
}
