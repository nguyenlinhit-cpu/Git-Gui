<?php

declare(strict_types=1);

namespace Tests;

use App\GitHub\GhException;
use App\GitHub\GhLocator;
use App\GitHub\GhRunner;
use App\GitHub\Repositories\CloneGitHubRepository;
use App\GitHub\Repositories\ListGitHubRepositories;
use App\GitHub\Repositories\PublishGitHubRepository;
use App\GitHub\Status\CheckGitHubEnvironment;
use PHPUnit\Framework\TestCase;

final class GitHubServicesTest extends TestCase
{
    public function testGhLocatorThrowsWhenConfiguredPathDoesNotExist(): void
    {
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'khong-ton-tai-' . bin2hex(random_bytes(4))
            . DIRECTORY_SEPARATOR . 'gh';

        $this->expectException(GhException::class);
        (new GhLocator(['gh_path' => $missing]))->locate();
    }

    public function testGhLocatorExtractsVersion(): void
    {
        $this->assertSame(
            '2.108.0',
            GhLocator::extractVersion("gh version 2.108.0 (2026-12-16)\nhttps://github.com/cli/cli/releases/tag/v2.108.0\n"),
        );
    }

    public function testGhLocatorFindsGhWhenInstalled(): void
    {
        $locator = new GhLocator(['gh_path' => null, 'gh_timeout' => 15]);
        try {
            $path = $locator->locate();
        } catch (GhException) {
            $this->markTestSkipped('GitHub CLI (gh) chưa được cài trên môi trường này.');
        }

        $this->assertNotSame('', $path);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $locator->version());
    }

    public function testCheckGitHubEnvironmentParsers(): void
    {
        $authJson = json_encode([
            'hosts' => [
                'github.com' => [
                    [
                        'state' => 'success',
                        'active' => true,
                        'host' => 'github.com',
                        'login' => 'LoiHoRyan',
                        'scopes' => 'gist, read:org, repo',
                        'gitProtocol' => 'https',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $auth = CheckGitHubEnvironment::parseAuthStatusJson($authJson);
        $this->assertNotNull($auth);
        $this->assertTrue($auth['authenticated']);
        $this->assertSame('LoiHoRyan', $auth['account']);
        $this->assertSame('https', $auth['protocol']);

        $textAuth = CheckGitHubEnvironment::parseAuthStatusText(
            "github.com\n  ✓ Logged in to github.com account LoiHoRyan (keyring)\n  - Git operations protocol: https\n  - Token scopes: 'repo', 'read:org'\n",
            true,
        );
        $this->assertTrue($textAuth['authenticated']);
        $this->assertSame('LoiHoRyan', $textAuth['account']);
        $this->assertSame('repo, read:org', $textAuth['scopes']);

        $repoJson = json_encode([
            'nameWithOwner' => 'nguyenlinhit-cpu/Git-Gui',
            'url' => 'https://github.com/nguyenlinhit-cpu/Git-Gui',
            'defaultBranchRef' => ['name' => 'main'],
            'isPrivate' => false,
            'isFork' => false,
            'viewerPermission' => 'READ',
        ], JSON_THROW_ON_ERROR);

        $repo = CheckGitHubEnvironment::parseRepoViewJson($repoJson);
        $this->assertNotNull($repo);
        $this->assertSame('nguyenlinhit-cpu/Git-Gui', $repo['nameWithOwner']);
        $this->assertSame('main', $repo['defaultBranch']);
    }

    public function testListGitHubRepositoriesParsesJsonAndValidatesLimit(): void
    {
        $json = json_encode([
            [
                'nameWithOwner' => 'LoiHoRyan/Git-Gui',
                'description' => 'Fork Git GUI',
                'url' => 'https://github.com/LoiHoRyan/Git-Gui',
                'isPrivate' => false,
                'isFork' => true,
                'updatedAt' => '2026-12-27T14:00:00Z',
                'defaultBranchRef' => ['name' => 'main'],
            ],
        ], JSON_THROW_ON_ERROR);

        $repos = ListGitHubRepositories::parseJson($json);
        $this->assertCount(1, $repos);
        $this->assertSame('LoiHoRyan/Git-Gui', $repos[0]['nameWithOwner']);
        $this->assertTrue($repos[0]['isFork']);
        $this->assertSame('main', $repos[0]['defaultBranch']);

        $this->expectException(GhException::class);
        (new ListGitHubRepositories(new GhRunner('gh')))->run(0);
    }

    public function testCloneValidationRejectsInvalidInputs(): void
    {
        $cloner = new CloneGitHubRepository(new GhRunner('gh'));

        try {
            $cloner->run('invalid-repo', sys_get_temp_dir());
            $this->fail('Phải báo lỗi với tên repo không có owner/repo.');
        } catch (GhException $ex) {
            $this->assertStringContainsString('owner/repo', $ex->getMessage());
        }

        $this->expectException(GhException::class);
        $cloner->run('LoiHoRyan/Git-Gui', sys_get_temp_dir(), '../escape');
    }

    public function testPublishValidationRejectsInvalidInputs(): void
    {
        $publisher = new PublishGitHubRepository(new GhRunner('gh'));

        try {
            $publisher->run(sys_get_temp_dir(), '../bad', 'private');
            $this->fail('Phải báo lỗi với tên repo không hợp lệ.');
        } catch (GhException $ex) {
            $this->assertStringContainsString('không hợp lệ', $ex->getMessage());
        }

        $this->expectException(GhException::class);
        $publisher->run(sys_get_temp_dir(), 'valid-repo', 'internal');
    }
}
