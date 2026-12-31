<?php

declare(strict_types=1);
namespace Tests;
require_once __DIR__ . '/ReadPushPreviewTest.php';

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Push\ResolveGitHubPushTarget;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class ResolveGitHubPushTargetTest extends TestCase
{
    use PushRepositoryFixture;

    public function testMatchingRemoteIsReusedAndTokenStaysInEnvironment(): void
    {
        $store = new GitHubSessionStore($this->directory . '/session.json');
        $store->save('private-test-token', ['login' => 'owner', 'name' => 'Test', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-28');
        $resolver = new ResolveGitHubPushTarget($store);
        $this->commit('pending.txt', 'Commit visible in Push');
        foreach (['git@github.com:owner/project.git', 'https://github.com/owner/project.git', 'ssh://git@github.com/owner/project.git'] as $url) {
            $this->repo->runOrFail(['remote', 'set-url', '--push', 'origin', $url]);
            $target = $resolver->run($this->repo, 'owner', 'project', true);
            self::assertSame('origin', $target['remote']);
            self::assertSame('https://github.com/owner/project.git', $target['url']);
            self::assertArrayHasKey('GIT_CONFIG_VALUE_0', $target['env']);
            $configured = $this->repo->runner->run(['config', '--get', 'credential.helper'], $this->repo->path, null, $target['env']);
            self::assertTrue($configured->isSuccess(), $configured->stderr);
            self::assertSame("\n", $configured->stdout);
            $preview = (new \App\Git\Push\ReadPushPreview($this->repo))->run($this->remote, 'origin', 'main', true, $target['env']);
            self::assertSame('Commit visible in Push', $preview['commits'][0]['message']);
            self::assertStringNotContainsString('private-test-token', $this->repo->runOrFail(['config', '--list'])->stdout);
        }
        $this->repo->runOrFail(['remote', 'set-url', '--push', 'origin', 'https://github.com/other/project.git']);
        $target = $resolver->run($this->repo, 'owner', 'project', true);
        self::assertSame('git-gui/owner/project', $target['remote']);
        self::assertSame('https://github.com/owner/project.git', $target['url']);
        self::assertSame('https://github.com/other/project.git', trim($this->repo->runOrFail(['remote', 'get-url', '--push', 'origin'])->stdout));
        $this->repo->runOrFail(['remote', 'remove', 'origin']);
        $withoutRemote = $resolver->run($this->repo, 'owner', 'project', false);
        self::assertSame('git-gui/owner/project', $withoutRemote['remote']);
        self::assertSame([], $withoutRemote['env']);
        self::assertSame('', trim($this->repo->runOrFail(['remote'])->stdout));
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
