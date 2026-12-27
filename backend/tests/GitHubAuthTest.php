<?php

declare(strict_types=1);

namespace Tests;

use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Git\Identity\ConfigureGitIdentity;
use App\GitHub\AuthenticateGitHub;
use App\GitHub\GitHubApiClient;
use App\GitHub\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\GitHubSessionStore;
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
