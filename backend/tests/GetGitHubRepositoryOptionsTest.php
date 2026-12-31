<?php

declare(strict_types=1);

namespace Tests;

use App\GitHub\Repository\GetGitHubRepositoryOptions;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class GetGitHubRepositoryOptionsTest extends TestCase
{
    public function testLoadsTemplatesAndPropagatesFailures(): void
    {
        $directory = sys_get_temp_dir() . '/repo-options-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $store = new GitHubSessionStore($directory . '/session.json');
        $store->save('test-token', ['login' => 'owner', 'name' => 'Owner', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-27');
        try {
            $client = new GitHubApiClient(static fn ($url): array => ['status' => 200,
                'body' => str_contains($url, 'gitignore') ? '["Node","PHP"]' : '[{"key":"mit","name":"MIT License"}]']);
            self::assertSame(['gitignores' => ['Node', 'PHP'], 'licenses' => [['key' => 'mit', 'name' => 'MIT License']]],
                (new GetGitHubRepositoryOptions($client, $store))->run());
            $client = new GitHubApiClient(static fn (): array => ['status' => 403, 'body' => '{"message":"Rate limited"}']);
            try {
                (new GetGitHubRepositoryOptions($client, $store))->run();
                self::fail('Should report failure');
            } catch (GitHubException $error) {
                self::assertSame(403, $error->status);
            }
            $store->clear();
            $this->expectException(GitHubException::class);
            (new GetGitHubRepositoryOptions($client, $store))->run();
        } finally {
            if (is_file($store->path())) unlink($store->path());
            rmdir($directory);
        }
    }
}
