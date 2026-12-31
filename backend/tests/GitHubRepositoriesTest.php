<?php

declare(strict_types=1);

namespace Tests;

use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Repositories\CloneGitHubRepository;
use App\GitHub\Repositories\ListGitHubRepositories;
use App\GitHub\Repositories\PublishGitHubRepository;
use PHPUnit\Framework\TestCase;

final class GitHubRepositoriesTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeDir($dir);
        }
        $this->tempDirs = [];
    }

    public function testListRequiresLoginAndSupportsPatFallback(): void
    {
        $stateDir = $this->makeTempDir();
        $store = new GitHubSessionStore($stateDir . DIRECTORY_SEPARATOR . 'github-session.json');
        $cli = new GitHubCliClient('', $stateDir);

        try {
            (new ListGitHubRepositories($store, $cli))->run();
            $this->fail('Phải yêu cầu đăng nhập khi chưa có phiên.');
        } catch (GitHubException $ex) {
            $this->assertSame(401, $ex->status);
        }

        $store->save('ghp_test_token', [
            'login' => 'LoiHoRyan',
            'name' => 'LoiHoRyan',
            'email' => null,
            'avatarUrl' => '',
            'profileUrl' => 'https://github.com/LoiHoRyan',
        ], gmdate('c'));

        $api = new GitHubApiClient(static function (string $url, array $headers, string $method): array {
            return [
                'status' => 200,
                'body' => json_encode([
                    [
                        'full_name' => 'LoiHoRyan/Git-Gui',
                        'description' => 'Fork Git GUI',
                        'html_url' => 'https://github.com/LoiHoRyan/Git-Gui',
                        'private' => false,
                        'fork' => true,
                        'default_branch' => 'main',
                        'updated_at' => '2026-12-27T14:00:00Z',
                    ],
                ], JSON_THROW_ON_ERROR),
            ];
        });

        $repos = (new ListGitHubRepositories($store, $cli, $api))->run(10);
        $this->assertCount(1, $repos);
        $this->assertSame('LoiHoRyan/Git-Gui', $repos[0]['nameWithOwner']);
        $this->assertTrue($repos[0]['isFork']);
        $this->assertSame('main', $repos[0]['defaultBranch']);
    }

    public function testListParsesCliJsonAndValidatesLimit(): void
    {
        $json = json_encode([
            [
                'nameWithOwner' => 'nguyenlinhit-cpu/Git-Gui',
                'description' => 'PHP Git GUI',
                'url' => 'https://github.com/nguyenlinhit-cpu/Git-Gui',
                'isPrivate' => false,
                'isFork' => false,
                'updatedAt' => '2026-12-27T14:00:00Z',
                'defaultBranchRef' => ['name' => 'features'],
            ],
        ], JSON_THROW_ON_ERROR);

        $repos = ListGitHubRepositories::parseCliJson($json);
        $this->assertCount(1, $repos);
        $this->assertSame('features', $repos[0]['defaultBranch']);

        $this->expectException(GitHubException::class);
        (new ListGitHubRepositories())->run(0);
    }

    public function testCloneValidatesSlugAndTargetFolder(): void
    {
        $stateDir = $this->makeTempDir();
        $store = new GitHubSessionStore($stateDir . DIRECTORY_SEPARATOR . 'github-session.json');
        $cloner = new CloneGitHubRepository($store, new GitHubCliClient('', $stateDir));

        foreach (['invalid-repo', '../bad', '-evil/repo', 'owner/.'] as $badSlug) {
            try {
                $cloner->run($badSlug, $stateDir);
                $this->fail("Phải từ chối slug: {$badSlug}");
            } catch (GitHubException $ex) {
                $this->assertSame(400, $ex->status);
            }
        }

        $this->expectException(GitHubException::class);
        $cloner->run('LoiHoRyan/Git-Gui', $stateDir, '../escape');
    }

    public function testPublishValidatesAndSupportsPatFallback(): void
    {
        $stateDir = $this->makeTempDir();
        $repoDir = $this->makeTempDir();
        $runner = new GitRunner((new GitLocator(['git_path' => null]))->locate());
        $this->assertTrue($runner->run(['init', '-b', 'main'], $repoDir)->isSuccess());
        $repo = new GitRepository($runner, $repoDir);

        $store = new GitHubSessionStore($stateDir . DIRECTORY_SEPARATOR . 'github-session.json');
        $store->save('ghp_test_token', [
            'login' => 'LoiHoRyan',
            'name' => 'LoiHoRyan',
            'email' => null,
            'avatarUrl' => '',
            'profileUrl' => 'https://github.com/LoiHoRyan',
        ], gmdate('c'));

        $remoteBare = $this->makeTempDir();
        $this->assertTrue($runner->run(['init', '--bare'], $remoteBare)->isSuccess());

        $api = new GitHubApiClient(static function () use ($remoteBare): array {
            return [
                'status' => 201,
                'body' => json_encode([
                    'name' => 'demo-repo',
                    'owner' => ['login' => 'LoiHoRyan'],
                    'full_name' => 'LoiHoRyan/demo-repo',
                    'html_url' => 'https://github.com/LoiHoRyan/demo-repo',
                    'clone_url' => $remoteBare,
                ], JSON_THROW_ON_ERROR),
            ];
        });

        $publisher = new PublishGitHubRepository($store, new GitHubCliClient('', $stateDir), $api);

        try {
            $publisher->run($repo, '../bad', 'private', false);
            $this->fail('Phải từ chối tên repo ../bad.');
        } catch (GitHubException $ex) {
            $this->assertSame(400, $ex->status);
        }

        $published = $publisher->run($repo, 'demo-repo', 'private', false);
        $this->assertSame('LoiHoRyan/demo-repo', $published['name']);
        $this->assertSame('private', $published['visibility']);
        $this->assertSame('https://github.com/LoiHoRyan/demo-repo', $published['url']);
        $remoteCheck = $repo->run(['remote', 'get-url', 'origin']);
        $this->assertTrue($remoteCheck->isSuccess());
        $this->assertSame($remoteBare, trim($remoteCheck->stdout));
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gitgui_ghrepo_' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $path = $item->getPathname();
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($path);
            } else {
                @chmod($path, 0666);
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
