<?php

declare(strict_types=1);

namespace Tests;

use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Git\Identity\ConfigureGitIdentity;
use App\GitHub\Auth\AuthenticateGitHub;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Repository\ListGitHubRepositories;
use App\GitHub\Repository\ReadGitHubRepository;
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\Request;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;

final class GitHubAuthTest extends TestCase
{
    private string $tmpDir;
    private string $sessionFile;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/git-gui-github-test-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0700, true);
        $this->sessionFile = $this->tmpDir . '/github-session.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->sessionFile);
        @unlink($this->tmpDir . '/github-device.json');
        @unlink($this->tmpDir . '/gh-login.log');
        @unlink($this->tmpDir . '/gh-login.pid');
        @unlink($this->tmpDir . '/gh/hosts.yml');
        @rmdir($this->tmpDir . '/gh');
        @unlink($this->tmpDir . '/fake-gh');
        @rmdir($this->tmpDir);
    }

    public function testDeviceFlowStartPollAuthorizeAndLogout(): void
    {
        $pollCount = 0;
        $client = new GitHubApiClient(static function (string $url, array $headers, string $method, ?string $body) use (&$pollCount): array {
            if (str_contains($url, '/login/device/code')) {
                self::assertSame('POST', $method);
                self::assertStringContainsString('client_id=Ov23liTestApp', (string) $body);
                parse_str((string) $body, $request);
                self::assertSame('repo workflow read:org read:user user:email', $request['scope']);

                return [
                    'status' => 200,
                    'body' => json_encode([
                        'device_code' => 'dev_secret_code_999',
                        'user_code' => 'WDJB-MJHT',
                        'verification_uri' => 'https://github.com/login/device',
                        'expires_in' => 900,
                        'interval' => 5,
                    ], JSON_THROW_ON_ERROR),
                ];
            }

            if (str_contains($url, '/login/oauth/access_token')) {
                $pollCount++;
                if ($pollCount === 1) {
                    return ['status' => 200, 'body' => '{"error":"authorization_pending"}'];
                }
                if ($pollCount === 2) {
                    return ['status' => 200, 'body' => '{"error":"slow_down","interval":10}'];
                }

                return ['status' => 200, 'body' => '{"access_token":"gho_browserTokenXYZ","token_type":"bearer"}'];
            }

            return [
                'status' => 200,
                'body' => json_encode([
                    'login' => 'octocat',
                    'name' => 'The Octocat',
                    'email' => 'octocat@github.com',
                    'avatar_url' => 'https://avatars.githubusercontent.com/u/583231',
                    'html_url' => 'https://github.com/octocat',
                ], JSON_THROW_ON_ERROR),
            ];
        });

        $store = new GitHubSessionStore($this->sessionFile);
        $auth = new AuthenticateGitHub($client, $store, 'Ov23liTestApp', new GitHubCliClient('', $this->tmpDir));

        // Bắt đầu Device Flow — không lộ device_code
        $started = $auth->startDeviceLogin();
        self::assertSame('WDJB-MJHT', $started['userCode']);
        self::assertSame('https://github.com/login/device', $started['verificationUri']);
        self::assertArrayNotHasKey('deviceCode', $started);
        self::assertStringNotContainsString('dev_secret_code_999', json_encode($started, JSON_THROW_ON_ERROR));

        // Trạng thái đang chờ hiển thị pendingDevice
        $waiting = $auth->status();
        self::assertFalse($waiting['authenticated']);
        self::assertSame('WDJB-MJHT', $waiting['pendingDevice']['userCode']);

        // Poll lần 1: pending
        $p1 = $auth->pollDeviceLogin();
        self::assertSame('pending', $p1['status']);
        self::assertSame(5, $p1['interval']);

        // Poll lần 2: slow_down tăng interval lên 10
        $p2 = $auth->pollDeviceLogin();
        self::assertSame('pending', $p2['status']);
        self::assertSame(10, $p2['interval']);

        // Poll lần 3: đã xác nhận trên trình duyệt
        $p3 = $auth->pollDeviceLogin();
        self::assertSame('authorized', $p3['status']);
        self::assertTrue($p3['github']['authenticated']);
        self::assertSame('octocat', $p3['github']['user']['login']);
        self::assertStringNotContainsString('gho_browserTokenXYZ', json_encode($p3, JSON_THROW_ON_ERROR));

        // Đã xóa pendingDevice sau khi đăng nhập thành công
        $after = $auth->status();
        self::assertTrue($after['authenticated']);
        self::assertNull($after['pendingDevice']);

        // Đăng xuất
        $out = $auth->logout();
        self::assertFalse($out['authenticated']);
        self::assertFileDoesNotExist($this->sessionFile);
    }

    public function testDeviceFlowRequiresClientIdAndHandlesCancelOrDenied(): void
    {
        $client = new GitHubApiClient(static function (string $url): array {
            if (str_contains($url, '/login/device/code')) {
                return [
                    'status' => 200,
                    'body' => '{"device_code":"d1","user_code":"ABCD-1234","verification_uri":"https://github.com/login/device","expires_in":900,"interval":5}',
                ];
            }

            return ['status' => 200, 'body' => '{"error":"access_denied"}'];
        });
        $auth = new AuthenticateGitHub($client, new GitHubSessionStore($this->sessionFile), null, new GitHubCliClient('', $this->tmpDir));

        // Chưa có Client ID phải báo 400
        try {
            $auth->startDeviceLogin();
            self::fail('Phải báo 400 khi thiếu Client ID.');
        } catch (GitHubException $ex) {
            self::assertSame(400, $ex->status);
        }

        // Nhập Client ID -> lưu lại -> từ chối trên GitHub trả 403 và xóa pending
        $auth->startDeviceLogin('Ov23liSavedId');
        try {
            $auth->pollDeviceLogin();
            self::fail('Phải báo 403 khi người dùng từ chối cấp quyền.');
        } catch (GitHubException $ex) {
            self::assertSame(403, $ex->status);
        }
        self::assertNull($auth->status()['pendingDevice']);
        self::assertTrue($auth->status()['deviceFlowReady']);

        // Hủy thủ công -> poll sau đó báo 410
        $auth->startDeviceLogin();
        $auth->cancelDeviceLogin();
        try {
            $auth->pollDeviceLogin();
            self::fail('Phải báo 410 sau khi hủy phiên Device Flow.');
        } catch (GitHubException $ex) {
            self::assertSame(410, $ex->status);
        }
    }

    public function testPatLoginStatusAndLogoutNeverExposeToken(): void
    {
        $client = new GitHubApiClient(static function (string $url): array {
            if (str_ends_with($url, '/user')) {
                return [
                    'status' => 200,
                    'body' => json_encode([
                        'login' => 'octocat',
                        'name' => 'The Octocat',
                        'email' => null,
                        'avatar_url' => 'https://avatars.githubusercontent.com/u/583231',
                        'html_url' => 'https://github.com/octocat',
                    ], JSON_THROW_ON_ERROR),
                ];
            }

            return [
                'status' => 200,
                'body' => json_encode([
                    ['email' => 'octocat@github.com', 'primary' => true, 'verified' => true],
                ], JSON_THROW_ON_ERROR),
            ];
        });
        $store = new GitHubSessionStore($this->sessionFile);
        $auth = new AuthenticateGitHub($client, $store);

        $secretToken = 'ghp_secretTestToken123456';
        $logged = $auth->login($secretToken, false);
        self::assertTrue($logged['authenticated']);
        self::assertSame('octocat@github.com', $logged['user']['email']);
        self::assertStringNotContainsString($secretToken, json_encode($logged, JSON_THROW_ON_ERROR));

        if (DIRECTORY_SEPARATOR === '/') {
            self::assertSame(0600, fileperms($this->sessionFile) & 0777);
        }

        $auth->logout();
        self::assertFalse($auth->status()['authenticated']);
    }

    public function testLoginRejectsEmptyInvalidAndUnauthorizedTokens(): void
    {
        $client = new GitHubApiClient(static fn (): array => [
            'status' => 401,
            'body' => '{"message":"Bad credentials"}',
        ]);
        $auth = new AuthenticateGitHub($client, new GitHubSessionStore($this->sessionFile));

        foreach (['', '   ', "ghp_bad token", "ghp_bad\ntoken"] as $bad) {
            try {
                $auth->login($bad);
                self::fail('Phải từ chối token không hợp lệ.');
            } catch (GitHubException $ex) {
                self::assertSame(400, $ex->status);
            }
        }

        try {
            $auth->login('ghp_expiredToken');
            self::fail('Phải báo 401 khi GitHub từ chối token.');
        } catch (GitHubException $ex) {
            self::assertSame(401, $ex->status);
        }
    }

    public function testLoginWithSyncIdentityHandlesPrivateEmailGracefully(): void
    {
        $client = new GitHubApiClient(static function (string $url): array {
            if (str_ends_with($url, '/user')) {
                return ['status' => 200, 'body' => '{"login":"private-user","name":"Private User","email":null}'];
            }

            return ['status' => 403, 'body' => '{"message":"Resource not accessible"}'];
        });
        $auth = new AuthenticateGitHub($client, new GitHubSessionStore($this->sessionFile));

        $result = $auth->login('github_pat_valid123', true, new ConfigureGitIdentity(new GitRunner('git', 5)));
        self::assertTrue($result['authenticated']);
        self::assertFalse($result['identitySynced']);
        self::assertNotNull($result['identityHint']);
    }

    public function testApiControllerGitHubDeviceAndLogoutEndpoints(): void
    {
        $client = new GitHubApiClient(static function (string $url): array {
            if (str_contains($url, '/login/device/code')) {
                return ['status' => 200, 'body' => '{"device_code":"d_api","user_code":"EFGH-5678","verification_uri":"https://github.com/login/device","expires_in":900,"interval":5}'];
            }
            if (str_contains($url, '/login/oauth/access_token')) {
                return ['status' => 200, 'body' => '{"access_token":"gho_apiToken"}'];
            }

            return ['status' => 200, 'body' => '{"login":"dev","name":"Dev User","email":"dev@example.com","avatar_url":"https://avatars.githubusercontent.com/u/1","html_url":"https://github.com/dev"}'];
        });
        $auth = new AuthenticateGitHub($client, new GitHubSessionStore($this->sessionFile), 'Ov23liCtrl', new GitHubCliClient('', $this->tmpDir));
        $guard = new PathGuard([$this->tmpDir]);

        $start = $this->controller(new Request(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/github/device/start'], [], '{"syncIdentity":false}'), $guard, $auth)->githubDeviceStart();
        self::assertSame('EFGH-5678', $start['device']['userCode']);

        $poll = $this->controller(new Request(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/github/device/poll'], [], '{}'), $guard, $auth)->githubDevicePoll();
        self::assertSame('authorized', $poll['status']);
        self::assertSame('dev', $poll['github']['user']['login']);
        self::assertStringNotContainsString('gho_apiToken', json_encode($poll, JSON_THROW_ON_ERROR));

        $logout = $this->controller(new Request(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/github/logout'], [], '{}'), $guard, $auth)->githubLogout();
        self::assertFalse($logout['github']['authenticated']);

        try {
            $this->controller(new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/github/device/start'], []), $guard, $auth)->githubDeviceStart();
            self::fail('GET /api/github/device/start phải trả 405.');
        } catch (HttpException $ex) {
            self::assertSame(405, $ex->status);
        }
    }

    public function testGitHubCliWebLoginStartPollAndLogout(): void
    {
        if (DIRECTORY_SEPARATOR !== '/') {
            self::markTestSkipped('Fake shell script test chỉ chạy trên Unix.');
        }

        $fakeGh = $this->tmpDir . '/fake-gh';
        file_put_contents($fakeGh, <<<'SH'
#!/bin/sh
if [ "$1" = "auth" ] && [ "$2" = "login" ]; then
  case " $* " in *" --scopes workflow "*) ;; *) exit 1 ;; esac
  echo "! First copy your one-time code: CAFE-9001"
  echo "Open this URL to continue in your web browser: https://github.com/login/device"
  sleep 1
  mkdir -p "$GH_CONFIG_DIR"
  printf "github.com:\n    oauth_token: gho_fake_cli_token\n" > "$GH_CONFIG_DIR/hosts.yml"
  exit 0
fi
if [ "$1" = "api" ] && [ "$2" = "user" ]; then
  echo '{"login":"cli-user","name":"CLI User","email":"cli@example.com","avatar_url":"https://avatars.githubusercontent.com/u/9","html_url":"https://github.com/cli-user"}'
  exit 0
fi
if [ "$1" = "auth" ] && [ "$2" = "logout" ]; then
  rm -f "$GH_CONFIG_DIR/hosts.yml"
  exit 0
fi
exit 1
SH
        );
        chmod($fakeGh, 0700);

        $cli = new GitHubCliClient($fakeGh, $this->tmpDir);
        $auth = new AuthenticateGitHub(new GitHubApiClient(), new GitHubSessionStore($this->sessionFile), null, $cli);

        self::assertTrue($auth->status()['cliAvailable']);
        self::assertTrue($auth->status()['deviceFlowReady']);

        $started = $auth->startDeviceLogin();
        self::assertSame('CAFE-9001', $started['userCode']);
        self::assertSame('https://github.com/login/device', $started['verificationUri']);

        // Đợi fake-gh ghi hosts.yml
        $authorized = null;
        for ($i = 0; $i < 25; $i++) {
            $poll = $auth->pollDeviceLogin();
            if ($poll['status'] === 'authorized') {
                $authorized = $poll;
                break;
            }
            usleep(100_000);
        }

        self::assertNotNull($authorized);
        self::assertSame('cli-user', $authorized['github']['user']['login']);
        self::assertStringNotContainsString('gho_fake_cli_token', json_encode($authorized, JSON_THROW_ON_ERROR));

        $afterLogout = $auth->logout();
        self::assertFalse($afterLogout['authenticated']);
        self::assertFileDoesNotExist($this->tmpDir . '/gh/hosts.yml');
    }

    public function testGitHubCliPrefersUserPathAndFallsBackToBundledBinary(): void
    {
        if (DIRECTORY_SEPARATOR !== '/') {
            self::markTestSkipped('Kiểm tra đường dẫn thực thi chỉ chạy trên Unix.');
        }

        $userBinDir = $this->tmpDir . '/user-bin';
        $bundledBinDir = $this->tmpDir . '/bundled-bin';
        mkdir($userBinDir, 0700, true);
        mkdir($bundledBinDir, 0700, true);

        $userGh = $userBinDir . '/gh';
        $bundledGh = $bundledBinDir . '/gh';
        file_put_contents($userGh, "#!/bin/sh\necho user-gh\n");
        file_put_contents($bundledGh, "#!/bin/sh\necho bundled-gh\n");
        chmod($userGh, 0700);
        chmod($bundledGh, 0700);

        $prevPath = getenv('PATH');
        $prevBundled = getenv('GIT_GUI_BUNDLED_GH');
        try {
            // 1. Máy người dùng có sẵn gh trong PATH -> ưu tiên gh của người dùng
            putenv('PATH=' . $userBinDir . PATH_SEPARATOR . $bundledBinDir);
            putenv('GIT_GUI_BUNDLED_GH=' . $bundledGh);
            $cli = new GitHubCliClient(null, $this->tmpDir);
            self::assertTrue($cli->isAvailable());
            self::assertSame($userGh, $cli->binaryPath());

            // 2. Máy người dùng không có gh -> dùng bản gh nhúng qua hậu tố PATH
            putenv('PATH=/nonexistent' . PATH_SEPARATOR . $bundledBinDir);
            putenv('GIT_GUI_BUNDLED_GH');
            $cliViaSuffix = new GitHubCliClient(null, $this->tmpDir);
            self::assertSame($bundledGh, $cliViaSuffix->binaryPath());

            // 3. PATH không có gh nhưng có GIT_GUI_BUNDLED_GH -> dùng bản nhúng
            putenv('PATH=/nonexistent');
            putenv('GIT_GUI_BUNDLED_GH=' . $bundledGh);
            $cliViaEnv = new GitHubCliClient(null, $this->tmpDir);
            self::assertSame($bundledGh, $cliViaEnv->binaryPath());

            // 4. Không có cả PATH lẫn bản nhúng -> báo không khả dụng
            putenv('PATH=/nonexistent');
            putenv('GIT_GUI_BUNDLED_GH');
            $cliMissing = new GitHubCliClient(null, $this->tmpDir);
            self::assertFalse($cliMissing->isAvailable());
            self::assertNull($cliMissing->binaryPath());
        } finally {
            putenv($prevPath === false ? 'PATH' : 'PATH=' . $prevPath);
            putenv($prevBundled === false ? 'GIT_GUI_BUNDLED_GH' : 'GIT_GUI_BUNDLED_GH=' . $prevBundled);
            @unlink($userGh);
            @unlink($bundledGh);
            @rmdir($userBinDir);
            @rmdir($bundledBinDir);
        }
    }

    public function testListGitHubRepositoriesSupportsTokenCliAndRequiresLogin(): void
    {
        $store = new GitHubSessionStore($this->sessionFile);
        $client = new GitHubApiClient(static function (string $url): array {
            if (str_contains($url, '/user/repos')) {
                parse_str(parse_url($url, PHP_URL_QUERY), $query);
                self::assertSame('owner,collaborator,organization_member', $query['affiliation']);
                return [
                    'status' => 200,
                    'body' => json_encode([
                        [
                            'name' => 'git-gui',
                            'full_name' => 'dev/git-gui',
                            'description' => 'Local PHP Git GUI',
                            'private' => false,
                            'fork' => false,
                            'language' => 'PHP',
                            'default_branch' => 'main',
                            'stargazers_count' => 12,
                            'pushed_at' => '2026-12-27T10:00:00Z',
                            'html_url' => 'https://github.com/dev/git-gui',
                            'clone_url' => 'https://github.com/dev/git-gui.git',
                        ],
                        [
                            'name' => 'secret-notes',
                            'full_name' => 'other/secret-notes',
                            'description' => null,
                            'private' => true,
                            'fork' => false,
                            'language' => null,
                            'default_branch' => 'main',
                            'stargazers_count' => 0,
                            'updated_at' => '2026-12-26T08:00:00Z',
                            'html_url' => 'https://github.com/dev/secret-notes',
                            'clone_url' => 'https://github.com/dev/secret-notes.git',
                        ],
                    ], JSON_THROW_ON_ERROR),
                ];
            }

            return ['status' => 200, 'body' => '{"login":"dev","name":"Dev","email":"dev@example.com"}'];
        });
        $listService = new ListGitHubRepositories($client, $store, new GitHubCliClient('', $this->tmpDir));

        // Chưa đăng nhập -> 401
        try {
            $listService->run();
            self::fail('Phải báo 401 khi chưa đăng nhập.');
        } catch (GitHubException $ex) {
            self::assertSame(401, $ex->status);
        }

        // Đăng nhập bằng token -> liệt kê đúng danh sách repo
        $store->save('ghp_valid_token', ['login' => 'dev', 'name' => 'Dev', 'email' => 'dev@example.com', 'avatarUrl' => '', 'profileUrl' => 'https://github.com/dev'], '2026-12-27T10:00:00Z');
        $repos = $listService->run();
        self::assertCount(2, $repos);
        self::assertSame('git-gui', $repos[0]['name']);
        self::assertFalse($repos[0]['private']);
        self::assertSame('PHP', $repos[0]['language']);
        self::assertSame(12, $repos[0]['stars']);
        self::assertTrue($repos[1]['private']);
        self::assertSame('other/secret-notes', $repos[1]['fullName']);
        $binary = $this->tmpDir . '/fake-gh';
        file_put_contents($binary, <<<'SH'
#!/bin/sh
case "$2" in
  *'affiliation=owner,collaborator,organization_member&'*) printf '%s' '[{"name":"shared","full_name":"other/shared"}]' ;;
  *) exit 1 ;;
esac
SH);
        chmod($binary, 0700);
        $cli = new GitHubCliClient($binary, $this->tmpDir);
        self::assertSame('other/shared', $cli->fetchUserRepos()[0]['full_name']);

        // Kiểm tra qua ApiController::githubRepos()
        $guard = new PathGuard([$this->tmpDir]);
        $ctrl = new ApiController(
            new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/github/repos'], []),
            $guard,
            new GitLocator([]),
            new GitRunner('git', 5),
            $this->tmpDir,
            null,
            $listService,
        );
        $apiResp = $ctrl->githubRepos();
        self::assertCount(2, $apiResp['repos']);

        // Sai method POST -> 405
        try {
            (new ApiController(
                new Request(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/github/repos'], [], '{}'),
                $guard,
                new GitLocator([]),
                new GitRunner('git', 5),
                $this->tmpDir,
                null,
                $listService,
            ))->githubRepos();
            self::fail('POST /api/github/repos phải trả 405.');
        } catch (HttpException $ex) {
            self::assertSame(405, $ex->status);
        }
    }

    public function testReadGitHubRepositoryOverviewFileAndValidation(): void
    {
        $store = new GitHubSessionStore($this->sessionFile);
        $store->save('ghp_reader_token', ['login' => 'linh', 'name' => 'Linh', 'email' => null, 'avatarUrl' => '', 'profileUrl' => 'https://github.com/linh'], '2026-12-27T10:00:00Z');

        $permissions = [];
        $archived = false;
        $disabled = false;
        $client = new GitHubApiClient(static function (string $url) use (&$permissions, &$archived, &$disabled): array {
            if (str_ends_with($url, '/repos/linh/Git-Gui')) {
                return [
                    'status' => 200,
                    'body' => json_encode([
                        'permissions' => $permissions,
                        'archived' => $archived,
                        'disabled' => $disabled,
                        'name' => 'Git-Gui',
                        'full_name' => 'linh/Git-Gui',
                        'description' => 'Công cụ Git GUI viết bằng PHP',
                        'private' => false,
                        'default_branch' => 'main',
                        'stargazers_count' => 2,
                        'subscribers_count' => 1,
                        'forks_count' => 1,
                        'license' => ['name' => 'MIT License', 'spdx_id' => 'MIT'],
                        'owner' => ['login' => 'linh', 'avatar_url' => 'https://avatars.githubusercontent.com/u/1'],
                        'html_url' => 'https://github.com/linh/Git-Gui',
                        'clone_url' => 'https://github.com/linh/Git-Gui.git',
                    ], JSON_THROW_ON_ERROR),
                ];
            }
            if (str_contains($url, '/contents/README.md')) {
                return [
                    'status' => 200,
                    'body' => json_encode([
                        'name' => 'README.md',
                        'path' => 'README.md',
                        'type' => 'file',
                        'size' => 14,
                        'encoding' => 'base64',
                        'content' => base64_encode("# Git GUI\nHi!\n"),
                        'html_url' => 'https://github.com/linh/Git-Gui/blob/main/README.md',
                    ], JSON_THROW_ON_ERROR),
                ];
            }
            if (str_contains($url, '/contents?ref=')) {
                return [
                    'status' => 200,
                    'body' => json_encode([
                        ['name' => 'README.md', 'path' => 'README.md', 'type' => 'file', 'size' => 14],
                        ['name' => 'backend', 'path' => 'backend', 'type' => 'dir', 'size' => 0],
                    ], JSON_THROW_ON_ERROR),
                ];
            }
            if (str_contains($url, '/commits?sha=features')) {
                return [
                    'status' => 200,
                    'body' => json_encode([[
                        'sha' => 'bbbb111222333444',
                        'commit' => ['message' => 'Thêm script Python', 'author' => ['name' => 'Linh', 'date' => '2026-12-27T09:00:00Z']],
                        'author' => ['login' => 'linh', 'avatar_url' => 'https://avatars.githubusercontent.com/u/1'],
                    ]], JSON_THROW_ON_ERROR),
                ];
            }
            if (str_contains($url, '/git/trees/bbbb111222333444?recursive=1')) {
                return [
                    'status' => 200,
                    'body' => json_encode([
                        'tree' => [
                            ['path' => 'app.py', 'type' => 'blob', 'size' => 600],
                            ['path' => 'index.php', 'type' => 'blob', 'size' => 400],
                            ['path' => 'vendor/lib.php', 'type' => 'blob', 'size' => 9000],
                            ['path' => 'assets/lib.min.js', 'type' => 'blob', 'size' => 5000],
                            ['path' => 'README.md', 'type' => 'blob', 'size' => 300],
                        ],
                    ], JSON_THROW_ON_ERROR),
                ];
            }
            if (str_contains($url, '/git/trees/cccc999888777666?recursive=1')) {
                return [
                    'status' => 200,
                    'body' => json_encode([
                        'tree' => [
                            ['path' => 'src/main.zig', 'type' => 'blob', 'size' => 500],
                            ['path' => 'build.zig.zon', 'type' => 'blob', 'size' => 100],
                            ['path' => 'setup.iss', 'type' => 'blob', 'size' => 200],
                            ['path' => 'run.bat', 'type' => 'blob', 'size' => 100],
                            ['path' => 'Makefile', 'type' => 'blob', 'size' => 50],
                            ['path' => 'views/home.blade.php', 'type' => 'blob', 'size' => 50],
                        ],
                    ], JSON_THROW_ON_ERROR),
                ];
            }
            if (str_contains($url, '/commits?')) {
                return [
                    'status' => 200,
                    'body' => json_encode([[
                        'sha' => 'a5105c61234567890',
                        'commit' => ['message' => "Tái cấu trúc dự án\nChi tiết", 'author' => ['name' => 'Linh', 'date' => '2026-12-27T08:00:00Z']],
                        'author' => ['login' => 'linh', 'avatar_url' => 'https://avatars.githubusercontent.com/u/1'],
                    ]], JSON_THROW_ON_ERROR),
                ];
            }
            if (str_contains($url, '/branches?')) {
                return [
                    'status' => 200,
                    'body' => json_encode([
                        ['name' => 'main', 'commit' => ['sha' => 'a5105c61234567890']],
                        ['name' => 'features', 'commit' => ['sha' => 'bbbb111222333444']],
                        ['name' => 'UX/UI-(-zig)', 'commit' => ['sha' => 'cccc999888777666']],
                    ], JSON_THROW_ON_ERROR),
                ];
            }
            if (str_contains($url, '/tags?')) {
                return ['status' => 200, 'body' => '[{"name":"v1.0.0"}]'];
            }
            if (str_contains($url, '/contributors?')) {
                return ['status' => 200, 'body' => '[{"login":"linh","avatar_url":"https://avatars.githubusercontent.com/u/1","contributions":15,"html_url":"https://github.com/linh"}]'];
            }
            if (str_ends_with($url, '/languages')) {
                return ['status' => 200, 'body' => '{"PHP":800,"JavaScript":200}'];
            }

            return ['status' => 404, 'body' => '{"message":"Not Found"}'];
        });

        $reader = new ReadGitHubRepository($client, $store, new GitHubCliClient('', $this->tmpDir));
        $guard = new PathGuard([$this->tmpDir]);

        $overview = (new ApiController(
            new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/github/repo'], ['owner' => 'linh', 'repo' => 'Git-Gui']),
            $guard,
            new GitLocator([]),
            new GitRunner('git', 5),
            $this->tmpDir,
            null,
            null,
            $reader,
        ))->githubRepo();

        self::assertSame('Git-Gui', $overview['repository']['name']);
        self::assertTrue($overview['repository']['isOwner']);
        self::assertFalse($overview['repository']['canFork']);
        $store->save('ghp_reader_token', ['login' => 'visitor'], '2026-12-27T10:00:00Z');
        $visitorOverview = $reader->readOverview('linh', 'Git-Gui');
        self::assertFalse($visitorOverview['repository']['isOwner']);
        self::assertTrue($visitorOverview['repository']['canFork']);
        self::assertFalse($visitorOverview['repository']['canPush']);
        foreach ([['push' => true], ['admin' => true]] as $permissions) {
            $collaboratorOverview = $reader->readOverview('linh', 'Git-Gui');
            self::assertFalse($collaboratorOverview['repository']['isOwner']);
            self::assertTrue($collaboratorOverview['repository']['canPush']);
        }
        $archived = true;
        self::assertFalse($reader->readOverview('linh', 'Git-Gui')['repository']['canPush']);
        $archived = false;
        $disabled = true;
        self::assertFalse($reader->readOverview('linh', 'Git-Gui')['repository']['canPush']);
        $disabled = false;
        $permissions = ['push' => 'true'];
        self::assertFalse($reader->readOverview('linh', 'Git-Gui')['repository']['canPush']);

        self::assertSame('MIT License', $overview['repository']['license']);
        self::assertSame('main', $overview['branch']);
        self::assertSame(['main', 'features', 'UX/UI-(-zig)'], $overview['branches']);
        self::assertSame(1, $overview['tagsCount']);
        self::assertSame('a5105c6', $overview['latestCommit']['shortSha']);
        // Thư mục được xếp trước tệp
        self::assertSame('backend', $overview['entries'][0]['name']);
        self::assertSame('dir', $overview['entries'][0]['type']);
        self::assertSame('README.md', $overview['entries'][1]['name']);
        self::assertSame("# Git GUI\nHi!\n", $overview['readme']['content']);
        self::assertSame('PHP', $overview['languages'][0]['name']);
        self::assertSame(80.0, $overview['languages'][0]['percent']);
        self::assertSame('#4F5D95', $overview['languages'][0]['color']);

        // Đổi sang nhánh features -> Languages tính riêng theo cây tệp nhánh features (bỏ qua vendor/ và .min.js)
        $featureOverview = $reader->readOverview('linh', 'Git-Gui', 'features', '');
        self::assertSame('features', $featureOverview['branch']);
        self::assertCount(2, $featureOverview['languages']);
        self::assertSame('Python', $featureOverview['languages'][0]['name']);
        self::assertSame(60.0, $featureOverview['languages'][0]['percent']);
        self::assertSame('#3572A5', $featureOverview['languages'][0]['color']);
        self::assertSame('PHP', $featureOverview['languages'][1]['name']);
        self::assertSame(40.0, $featureOverview['languages'][1]['percent']);

        // Đổi sang nhánh có dấu `/` và các ngôn ngữ Linguist đầy đủ (.zig, .zig.zon, .iss, .bat, Makefile, .blade.php)
        $zigOverview = $reader->readOverview('linh', 'Git-Gui', 'UX/UI-(-zig)', '');
        self::assertSame('UX/UI-(-zig)', $zigOverview['branch']);
        $zigByName = [];
        foreach ($zigOverview['languages'] as $l) {
            $zigByName[$l['name']] = $l;
        }
        self::assertSame(60.0, $zigByName['Zig']['percent']);
        self::assertSame('#ec915c', $zigByName['Zig']['color']);
        self::assertSame(20.0, $zigByName['Inno Setup']['percent']);
        self::assertSame(10.0, $zigByName['Batchfile']['percent']);
        self::assertSame(5.0, $zigByName['Makefile']['percent']);
        self::assertSame(5.0, $zigByName['Blade']['percent']);

        // Đọc tệp qua /api/github/file
        $fileResp = (new ApiController(
            new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/github/file'], ['owner' => 'linh', 'repo' => 'Git-Gui', 'path' => 'README.md', 'ref' => 'main']),
            $guard,
            new GitLocator([]),
            new GitRunner('git', 5),
            $this->tmpDir,
            null,
            null,
            $reader,
        ))->githubFile();
        self::assertFalse($fileResp['file']['isBinary']);
        self::assertSame("# Git GUI\nHi!\n", $fileResp['file']['content']);

        // Chặn path traversal / owner sai -> 400
        try {
            $reader->readFile('linh', 'Git-Gui', '../secret.txt', 'main');
            self::fail('Phải chặn path traversal.');
        } catch (GitHubException $ex) {
            self::assertSame(400, $ex->status);
        }
    }

    public function testDownloadZipAndCloneSpecificBranch(): void
    {
        $store = new GitHubSessionStore($this->tmpDir . '/github.json');
        $store->save('ghp_valid_token_1234567890', [
            'login' => 'linh',
            'name' => 'Linh',
            'email' => 'linh@example.com',
            'avatarUrl' => '',
            'profileUrl' => 'https://github.com/linh',
        ], 'pat');

        $capturedUrl = null;
        $fakeZipBytes = "PK\x03\x04fake-zip-archive-bytes";
        $client = new GitHubApiClient(static function (string $url) use (&$capturedUrl, $fakeZipBytes): array {
            $capturedUrl = $url;
            if (str_contains($url, '/repos/linh/Git-Gui/zipball/UX/UI-')) {
                return ['status' => 200, 'body' => $fakeZipBytes];
            }

            return ['status' => 404, 'body' => '{"message":"Not Found"}'];
        });

        $reader = new ReadGitHubRepository($client, $store, new GitHubCliClient('', $this->tmpDir));
        $guard = new PathGuard([$this->tmpDir]);
        $runner = new GitRunner('git', 20);

        // 1. Tải ZIP qua /api/github/zip -> tên tệp là <repo>-<nhánh>.zip (khử ký tự `/` an toàn)
        $zipResp = (new ApiController(
            new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/github/zip'], [
                'owner' => 'linh',
                'repo' => 'Git-Gui',
                'ref' => 'UX/UI-(-trí)',
            ]),
            $guard,
            new GitLocator([]),
            $runner,
            $this->tmpDir,
            null,
            null,
            $reader,
        ))->githubZip();

        self::assertArrayHasKey('__binary', $zipResp);
        self::assertSame('application/zip', $zipResp['__binary']['contentType']);
        self::assertSame('Git-Gui-UX-UI-(-trí).zip', $zipResp['__binary']['filename']);
        self::assertSame($fakeZipBytes, $zipResp['__binary']['body']);
        self::assertIsString($capturedUrl);
        self::assertStringContainsString('/zipball/UX/', $capturedUrl);

        // 2. Clone thực tế một nhánh cụ thể từ repo Git cục bộ giả lập remote
        $remoteDir = $this->tmpDir . '/remote-origin';
        mkdir($remoteDir, 0777, true);
        self::assertTrue($runner->run(['init', '-b', 'main'], $remoteDir)->isSuccess());
        self::assertTrue($runner->run(['config', 'user.name', 'Test'], $remoteDir)->isSuccess());
        self::assertTrue($runner->run(['config', 'user.email', 'test@example.com'], $remoteDir)->isSuccess());
        file_put_contents($remoteDir . '/main-only.txt', "main\n");
        self::assertTrue($runner->run(['add', '.'], $remoteDir)->isSuccess());
        self::assertTrue($runner->run(['commit', '-m', 'Initial main'], $remoteDir)->isSuccess());

        self::assertTrue($runner->run(['checkout', '-b', 'features/clone-test'], $remoteDir)->isSuccess());
        unlink($remoteDir . '/main-only.txt');
        file_put_contents($remoteDir . '/feature.txt', "feature branch\n");
        self::assertTrue($runner->run(['add', '-A'], $remoteDir)->isSuccess());
        self::assertTrue($runner->run(['commit', '-m', 'Feature commit'], $remoteDir)->isSuccess());
        self::assertTrue($runner->run(['checkout', 'main'], $remoteDir)->isSuccess());

        $destParent = $this->tmpDir . '/clones';
        mkdir($destParent, 0777, true);

        $cloned = $reader->cloneBranch($runner, 'linh', 'Git-Gui', 'features/clone-test', $destParent, $remoteDir);
        self::assertSame('Git-Gui-features-clone-test', $cloned['folderName']);
        self::assertSame('features/clone-test', $cloned['branch']);
        self::assertFileExists($cloned['path'] . '/feature.txt');
        self::assertFileDoesNotExist($cloned['path'] . '/main-only.txt');
        self::assertSame('features/clone-test', trim($runner->run(['branch', '--show-current'], $cloned['path'])->stdout));

        // Clone trùng thư mục đích -> báo 409 để không ghi đè
        try {
            $reader->cloneBranch($runner, 'linh', 'Git-Gui', 'features/clone-test', $destParent, $remoteDir);
            self::fail('Phải từ chối khi thư mục đích đã tồn tại.');
        } catch (GitHubException $ex) {
            self::assertSame(409, $ex->status);
        }

        // 3. Khi không truyền targetDir, POST /api/github/clone tự chọn/tạo thư mục Downloads
        $prevXdgDownload = getenv('XDG_DOWNLOAD_DIR');
        $fakeDownloads = $this->tmpDir . '/Downloads';
        putenv('XDG_DOWNLOAD_DIR=' . $fakeDownloads);
        try {
            // Tạo sẵn thư mục đích trong Downloads để xác nhận endpoint trỏ đúng vào Downloads (409) mà không cần mạng GitHub
            mkdir($fakeDownloads . '/Git-Gui-main', 0777, true);
            $ctrl = new ApiController(
                new Request(
                    ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/github/clone'],
                    [],
                    json_encode(['owner' => 'linh', 'repo' => 'Git-Gui', 'ref' => 'main'], JSON_THROW_ON_ERROR),
                ),
                $guard,
                new GitLocator([]),
                $runner,
                $this->tmpDir,
                null,
                null,
                $reader,
            );
            try {
                $ctrl->githubClone();
                self::fail('Phải báo 409 vì thư mục đích trong Downloads đã tồn tại.');
            } catch (GitHubException $ex) {
                self::assertSame(409, $ex->status);
                self::assertStringContainsString('Downloads', $ex->getMessage());
                self::assertStringContainsString('Git-Gui-main', $ex->getMessage());
            }
        } finally {
            putenv($prevXdgDownload === false ? 'XDG_DOWNLOAD_DIR' : 'XDG_DOWNLOAD_DIR=' . $prevXdgDownload);
        }
    }

    private function controller(Request $request, PathGuard $guard, AuthenticateGitHub $auth): ApiController
    {
        return new ApiController(
            $request,
            $guard,
            new GitLocator([]),
            new GitRunner('git', 5),
            $this->tmpDir,
            $auth,
        );
    }
}
