<?php

declare(strict_types=1);

namespace Tests;

use App\GitHub\Repository\CreateGitHubRepository;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CreateGitHubRepositoryTest extends TestCase
{
    private string $directory;
    private GitHubSessionStore $store;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/create-repo-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        $this->store = new GitHubSessionStore($this->directory . '/session.json');
        $this->store->save('test-token', ['login' => 'owner', 'name' => 'Owner', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-27');
    }

    protected function tearDown(): void
    {
        if (is_file($this->store->path())) unlink($this->store->path());
        if (is_file($this->directory . '/fake-gh')) unlink($this->directory . '/fake-gh');
        rmdir($this->directory);
    }

    public function testCreateUsesOptionsAndReturnsOnlyPublicFields(): void
    {
        $client = new GitHubApiClient(static function ($url, $headers, $method, $body): array {
            self::assertSame('https://api.github.com/user/repos', $url);
            self::assertSame('POST', $method);
            self::assertContains('Authorization: Bearer test-token', $headers);
            self::assertSame(['name' => 'demo', 'description' => 'Mô tả', 'private' => true,
                'auto_init' => true, 'hash_algorithm' => 'sha256', 'gitignore_template' => 'Node', 'license_template' => 'mit'], json_decode($body, true));
            return ['status' => 201, 'body' => '{"name":"demo","owner":{"login":"owner"},"extra":"discard"}'];
        });
        self::assertSame(['name' => 'demo', 'owner' => 'owner'],
            (new CreateGitHubRepository($client, $this->store))->run(' demo ', 'Mô tả', true, true, 'Node', 'mit', 'sha256'));
    }

    public function testEmptyTemplatesAreOmittedAndUnicodeLimitWorks(): void
    {
        $client = new GitHubApiClient(static function ($url, $headers, $method, $body): array {
            $payload = json_decode($body, true);
            self::assertArrayNotHasKey('gitignore_template', $payload);
            self::assertArrayNotHasKey('license_template', $payload);
            self::assertFalse($payload['private']);
            self::assertFalse($payload['auto_init']);
            return ['status' => 201, 'body' => '{"name":"demo","owner":{"login":"owner"}}'];
        });
        (new CreateGitHubRepository($client, $this->store))->run('demo', str_repeat('ệ', 350), false, false, '', '', 'sha1');
    }

    public static function invalidInputs(): array
    {
        return [ [''], ['..'], ['bad/name'], [str_repeat('a', 101)], ['demo', str_repeat('ệ', 351)],
            ['demo', '', '../Node'], ['demo', '', '', 'bad/license'], ['demo', '', '', '', 'md5'] ];
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputBeforeCallingGitHub(string $name, string $description = '', string $ignore = '', string $license = '', string $hash = 'sha1'): void
    {
        $client = new GitHubApiClient(static function (): never { self::fail('Must not call GitHub'); });
        $this->expectException(GitHubException::class);
        $this->expectExceptionCode(400);
        (new CreateGitHubRepository($client, $this->store))->run($name, $description, false, false, $ignore, $license, $hash);
    }

    public function testRequiresLogin(): void
    {
        $this->store->clear();
        try {
            (new CreateGitHubRepository(store: $this->store))->run('demo', '', false, false, '', '', 'sha1');
            self::fail('Should require login');
        } catch (GitHubException $error) {
            self::assertSame(401, $error->status);
        }
    }

    public function testControllerAcceptsPostAndRejectsGet(): void
    {
        $client = new GitHubApiClient(static fn (): array => ['status' => 201,
            'body' => '{"name":"demo","owner":{"login":"owner"}}']);
        $creator = new CreateGitHubRepository($client, $this->store);
        $controller = fn (string $method): \App\Http\ApiController => new \App\Http\ApiController(
            new \App\Http\Request(['REQUEST_METHOD' => $method, 'REQUEST_URI' => '/api/github/create'], [], '{"name":"demo","private":true}'),
            new \App\Machine\Directories\PathGuard([$this->directory]),
            new \App\Git\GitLocator([]), new \App\Git\GitRunner('git', 5), $this->directory,
            githubRepoCreator: $creator,
        );
        self::assertSame('githubCreate', \App\Http\ApiController::ROUTES['/api/github/create']);
        self::assertSame(['repository' => ['name' => 'demo', 'owner' => 'owner']], $controller('POST')->githubCreate());
        try {
            $controller('GET')->githubCreate();
            self::fail('Must reject GET');
        } catch (\App\Http\HttpException $error) {
            self::assertSame(405, $error->status);
        }
    }

    public function testCliSessionUsesInternalToken(): void
    {
        $this->store->save('gh-cli', ['login' => 'owner', 'name' => 'Owner', 'email' => null, 'avatarUrl' => '', 'profileUrl' => ''], '2026-12-27');
        $binary = $this->directory . '/fake-gh';
        file_put_contents($binary, "#!/bin/sh\n[ \"\$1 \$2\" = 'auth token' ] || exit 1\nprintf cli-test-token\n");
        chmod($binary, 0700);
        $client = new GitHubApiClient(static function ($url, $headers): array {
            self::assertContains('Authorization: Bearer cli-test-token', $headers);
            return ['status' => 201, 'body' => '{"name":"demo","owner":{"login":"owner"}}'];
        });
        (new CreateGitHubRepository($client, $this->store, new GitHubCliClient($binary, $this->directory)))
            ->run('demo', '', false, false, '', '', 'sha1');
    }

    public static function failures(): array { return [[403], [422], [500]]; }

    #[DataProvider('failures')]
    public function testReportsGitHubErrors(int $status): void
    {
        $client = new GitHubApiClient(static fn (): array => ['status' => $status,
            'body' => '{"message":"Validation failed","errors":[{"message":"name already exists"}]}']);
        try {
            (new CreateGitHubRepository($client, $this->store))->run('demo', '', false, false, '', '', 'sha1');
            self::fail('Should fail');
        } catch (GitHubException $error) {
            self::assertSame($status === 500 ? 502 : $status, $error->status);
            self::assertStringContainsString('name already exists', $error->getMessage());
        }
    }
}
