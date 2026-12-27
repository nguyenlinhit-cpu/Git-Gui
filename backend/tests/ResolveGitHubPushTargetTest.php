<?php

declare(strict_types=1);
namespace Tests;
require_once __DIR__ . '/ReadPushPreviewTest.php';

use App\GitHub\GitHubSessionStore;
use App\GitHub\ResolveGitHubPushTarget;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class ResolveGitHubPushTargetTest extends TestCase
{
    use PushRepositoryFixture;

    public function testOnlyMatchingPushRemoteIsAcceptedAndTokenStaysInEnvironment(): void
    {
        $store = new GitHubSessionStore($this->directory . '/session.json');
        $store->save('private-test-token', ['login' => 'owner', 'name' => 'Test', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-28');
        $resolver = new ResolveGitHubPushTarget($store);
        foreach (['git@github.com:owner/project.git', 'https://github.com/owner/project.git', 'ssh://git@github.com/owner/project.git'] as $url) {
            $this->repo->runOrFail(['remote', 'set-url', '--push', 'origin', $url]);
            $target = $resolver->run($this->repo, 'owner', 'project', true);
            self::assertSame('origin', $target['remote']);
            self::assertSame('https://github.com/owner/project.git', $target['url']);
            self::assertArrayHasKey('GIT_CONFIG_VALUE_0', $target['env']);
            self::assertStringNotContainsString('private-test-token', $this->repo->runOrFail(['config', '--list'])->stdout);
        }
        $this->repo->runOrFail(['remote', 'set-url', '--push', 'origin', 'https://github.com/other/project.git']);
        $this->expectException(GitHubException::class);
        $resolver->run($this->repo, 'owner', 'project', true);
    }
    public function testLoginRequired(): void
    {
        $resolver = new ResolveGitHubPushTarget(new GitHubSessionStore($this->directory . '/missing.json'));
        $this->expectException(GitHubException::class);
        $resolver->run($this->repo, 'owner', 'project', false);
    }
    public function testInvalidOwnerRejected(): void
    {
        $this->expectException(GitHubException::class);
        (new ResolveGitHubPushTarget())->run($this->repo, 'bad/owner', 'project', false);
    }
}
