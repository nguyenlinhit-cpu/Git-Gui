<?php

declare(strict_types=1);

namespace Tests;

use App\Git\Commit\CreateCommit;
use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitRunner;
use App\Git\Identity\ConfigureGitIdentity;
use App\Git\RepositoryFiles\BrowseRepositoryFiles;
use App\Git\RepositoryFiles\SaveRepositoryFile;
use App\Git\Setup\InitializeRepository;
use App\Git\WorkingTree\ReadWorkingTreeStatus;
use App\Git\WorkingTree\StageChanges;
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\Request;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;

final class SaveRepositoryFileTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    private GitRunner $runner;

    private string $globalConfig;

    private string|false $previousGlobalConfig;

    protected function setUp(): void
    {
        $configDir = $this->makeTempDir();
        $this->globalConfig = $configDir . DIRECTORY_SEPARATOR . 'gitconfig';
        $this->previousGlobalConfig = getenv('GIT_CONFIG_GLOBAL');
        putenv('GIT_CONFIG_GLOBAL=' . $this->globalConfig);
        $this->runner = new GitRunner(
            (new GitLocator([]))->locate(),
            30,
        );
        (new ConfigureGitIdentity($this->runner))->setGlobal('Test User', 'test@example.com');
    }

    protected function tearDown(): void
    {
        putenv($this->previousGlobalConfig === false ? 'GIT_CONFIG_GLOBAL' : 'GIT_CONFIG_GLOBAL=' . $this->previousGlobalConfig);
        foreach (array_reverse($this->tempDirs) as $dir) {
            $this->removeDir($dir);
        }
    }

    public function testSaveUpdatesTrackedAndUntrackedFilesIncludingUnicodeAndEmptyContent(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'hello.php', "<?php\necho 'old';\n");
        (new StageChanges($repo))->run([], true);
        (new CreateCommit($repo))->run('initial');

        $saver = new SaveRepositoryFile($repo);
        $updated = "<?php\necho 'Xin chào tiếng Việt';\r\n";
        $result = $saver->run('hello.php', $updated);

        self::assertSame('hello.php', $result['file']);
        self::assertSame(strlen($updated), $result['bytes']);
        self::assertSame($updated, (new BrowseRepositoryFiles($repo))->run('hello.php')['code']);
        self::assertSame(['hello.php'], (new ReadWorkingTreeStatus($repo))->run()->toArray()['unstaged']);

        $emptyResult = $saver->run('hello.php', '');
        self::assertSame(0, $emptyResult['bytes']);
        self::assertSame('', (new BrowseRepositoryFiles($repo))->run('hello.php')['code']);

        $this->write($repo, 'notes/new.txt', 'draft');
        $saver->run('notes/new.txt', "draft 2\n");
        self::assertSame("draft 2\n", (new BrowseRepositoryFiles($repo))->run('notes/new.txt')['code']);
    }

    public function testSaveRejectsIgnoredGitInternalTraversalAndMissingFiles(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, '.gitignore', "secret.env\n");
        $this->write($repo, 'secret.env', "TOKEN=1\n");
        $this->write($repo, 'a.txt', "ok\n");
        (new StageChanges($repo))->run([], true);
        (new CreateCommit($repo))->run('init');

        $saver = new SaveRepositoryFile($repo);

        foreach (['secret.env', '.git/config', 'missing.txt'] as $badPath) {
            try {
                $saver->run($badPath, 'hacked');
                self::fail("Expected GitException for path {$badPath}");
            } catch (GitException $ex) {
                self::assertStringContainsString('Explorer', $ex->getMessage());
            }
        }

        foreach (['../outside.txt', '/etc/passwd', 'a/../b.txt'] as $traversalPath) {
            try {
                $saver->run($traversalPath, 'hacked');
                self::fail("Expected GitException for traversal path {$traversalPath}");
            } catch (GitException $ex) {
                self::assertStringContainsString('ngoài repo', $ex->getMessage());
            }
        }

        self::assertSame("TOKEN=1\n", file_get_contents($repo->path . DIRECTORY_SEPARATOR . 'secret.env'));
    }

    public function testSaveRejectsBinaryInvalidUtf8AndOversizedContent(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'a.txt', "ok\n");
        $saver = new SaveRepositoryFile($repo);

        foreach (["a\0b", "\xFF\xFE", str_repeat('x', SaveRepositoryFile::MAX_BYTES + 1)] as $badContent) {
            try {
                $saver->run('a.txt', $badContent);
                self::fail('Expected GitException for invalid content.');
            } catch (GitException $ex) {
                self::assertStringContainsString('512 KiB', $ex->getMessage());
            }
        }

        self::assertSame("ok\n", file_get_contents($repo->path . DIRECTORY_SEPARATOR . 'a.txt'));
    }

    public function testSaveRejectsSymlinkEscapingRepository(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Symlink test requires Unix permissions.');
        }
        $repo = $this->makeRepo();
        $outsideDir = $this->makeTempDir();
        $outsideFile = $outsideDir . '/target.txt';
        file_put_contents($outsideFile, 'outside');
        symlink($outsideFile, $repo->path . '/link.txt');

        $this->expectException(GitException::class);
        (new SaveRepositoryFile($repo))->run('link.txt', 'changed');
    }

    public function testApiControllerSaveFileValidatesMethodCwdAndPayload(): void
    {
        $repo = $this->makeRepo();
        $this->write($repo, 'index.js', "console.log(1);\n");

        $locator = new GitLocator([]);
        $guard = new PathGuard([$repo->path]);

        $okReq = new Request(
            ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/file/save'],
            [],
            json_encode(['cwd' => $repo->path, 'file' => 'index.js', 'content' => "console.log(2);\n"], JSON_THROW_ON_ERROR),
        );
        $controller = new ApiController($okReq, $guard, $locator, $this->runner, $repo->path);
        $res = $controller->saveFile();
        self::assertSame('index.js', $res['file']);
        self::assertSame("console.log(2);\n", file_get_contents($repo->path . '/index.js'));

        $getReq = new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/file/save'], [], '');
        try {
            (new ApiController($getReq, $guard, $locator, $this->runner, $repo->path))->saveFile();
            self::fail('Expected 405 for GET /api/file/save');
        } catch (HttpException $ex) {
            self::assertSame(405, $ex->status);
        }

        $noCwdReq = new Request(
            ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/file/save'],
            [],
            json_encode(['file' => 'index.js', 'content' => 'x'], JSON_THROW_ON_ERROR),
        );
        $this->expectException(HttpException::class);
        (new ApiController($noCwdReq, $guard, $locator, $this->runner, $repo->path))->saveFile();
    }

    private function makeRepo(): GitRepository
    {
        $dir = $this->makeTempDir();
        return (new InitializeRepository($this->runner))->run($dir, 'main');
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'git-gui-save-test-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        $real = realpath($dir);
        self::assertIsString($real);
        $this->tempDirs[] = $real;
        return $real;
    }

    private function write(GitRepository $repo, string $relative, string $content): void
    {
        $full = $repo->path . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $parent = dirname($full);
        if (!is_dir($parent)) {
            mkdir($parent, 0700, true);
        }
        file_put_contents($full, $content);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDir($path);
            }
        }
        @rmdir($dir);
    }
}
