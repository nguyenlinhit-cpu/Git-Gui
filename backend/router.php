<?php

declare(strict_types=1);

// Điểm vào của backend khi chạy bằng `php -S`: chỉ xử lý /api/*, còn lại trả cho frontend.
use App\Git\Commands\AddCommand;
use App\Git\Commands\BlameCommand;
use App\Git\Commands\CommitCommand;
use App\Git\Commands\DiffCommand;
use App\Git\Commands\LogCommand;
use App\Git\Commands\StatusCommand;
use App\Git\Dto\BlameLine;
use App\Git\Dto\LogEntry;
use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRepository;
use App\Git\GitRunner;

$root = dirname(__DIR__);
require $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$routes = [
    '/api/check',
    '/api/status',
    '/api/add',
    '/api/commit',
    '/api/log',
    '/api/diff',
    '/api/blame',
];
if (!is_string($path) || !in_array($path, $routes, true)) {
    return false; // php -S sẽ phục vụ file tĩnh trong thư mục frontend
}

$config = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
}

function requireMethod(string $expected): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === $expected) {
        return;
    }

    header('Allow: ' . $expected);
    sendJson(['ok' => false, 'error' => "Yêu cầu method {$expected}."], 405);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 1_048_576) {
        throw new GitException('Không đọc được body hoặc body vượt quá 1 MB.');
    }

    try {
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
        throw new GitException('Nội dung JSON không hợp lệ.');
    }

    if (!is_array($data)) {
        throw new GitException('Body phải là JSON object.');
    }

    return $data;
}

function stringParam(array $data, string $key, ?string $default = null): ?string
{
    if (!array_key_exists($key, $data) || $data[$key] === null) {
        return $default;
    }

    if (!is_string($data[$key])) {
        throw new GitException("Tham số {$key} phải là chuỗi.");
    }

    return $data[$key];
}

function boolParam(array $data, string $key): bool
{
    if (!array_key_exists($key, $data)) {
        return false;
    }

    $value = $data[$key];
    if (is_bool($value)) {
        return $value;
    }
    if ($value === 1 || $value === '1') {
        return true;
    }
    if ($value === 0 || $value === '0') {
        return false;
    }

    throw new GitException("Tham số {$key} phải là boolean.");
}

function queryString(string $key): ?string
{
    $value = $_GET[$key] ?? null;
    if ($value === null) {
        return null;
    }
    if (!is_string($value)) {
        throw new GitException("Tham số {$key} không hợp lệ.");
    }

    return $value === '' ? null : $value;
}

function queryIntOrNull(string $key): ?int
{
    $value = $_GET[$key] ?? null;
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
        throw new GitException("Tham số {$key} phải là số nguyên.");
    }

    return (int) $value;
}

function queryInt(string $key, int $default): int
{
    return queryIntOrNull($key) ?? $default;
}

function normalizeDir(string $path): string
{
    return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
}

function isWithin(string $path, string $root): bool
{
    $path = normalizeDir($path);
    $root = normalizeDir($root);
    if ($path === '' || $root === '') {
        return false;
    }

    if (PHP_OS_FAMILY === 'Windows') {
        if (strcasecmp($path, $root) === 0) {
            return true;
        }

        return strncasecmp($path, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) === 0;
    }

    return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
}

/**
 * @return list<string>
 */
function allowedRoots(array $config): array
{
    $configured = $config['allowed_roots'] ?? [];
    if (!is_array($configured) || $configured === []) {
        $configured = [dirname(__DIR__, 2)];
    }

    $roots = [];
    foreach ($configured as $item) {
        if (!is_string($item)) {
            continue;
        }
        $real = realpath($item);
        if ($real !== false && is_dir($real)) {
            $roots[] = $real;
        }
    }

    return $roots;
}

function resolveRepository(array $config, GitRunner $runner, ?string $requested = null): GitRepository
{
    $requested ??= queryString('cwd') ?? (string) (getcwd() ?: dirname(__DIR__));
    $real = realpath($requested);
    if ($real === false || !is_dir($real)) {
        throw new GitException("Thư mục không tồn tại: {$requested}");
    }

    $allowed = false;
    foreach (allowedRoots($config) as $root) {
        if (isWithin($real, $root)) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed) {
        throw new GitException(
            'Thư mục nằm ngoài danh sách cho phép. Hãy thêm vào allowed_roots trong config/app.php.',
        );
    }

    return new GitRepository($runner, $real);
}

try {
    $locator = new GitLocator($config);
    $gitPath = $locator->locate();
    $runner = new GitRunner($gitPath, (int) $config['git_timeout']);

    switch ($path) {
        case '/api/check':
            $cwd = getcwd() ?: '.';
            sendJson([
                'ok' => true,
                'gitPath' => $gitPath,
                'version' => $locator->version(),
                'cwd' => $cwd,
                'isRepository' => $runner->isRepository($cwd),
            ]);
            break;

        case '/api/status':
            requireMethod('GET');
            $status = (new StatusCommand(resolveRepository($config, $runner)))->run();
            sendJson(['ok' => true, 'status' => $status->toArray()]);
            break;

        case '/api/add':
            requireMethod('POST');
            $body = readJsonBody();
            $repo = resolveRepository($config, $runner, stringParam($body, 'cwd') ?? queryString('cwd'));
            $rawPaths = $body['paths'] ?? [];
            if (!is_array($rawPaths)) {
                throw new GitException('Tham số paths phải là mảng chuỗi.');
            }
            $paths = [];
            foreach ($rawPaths as $item) {
                if (!is_string($item)) {
                    throw new GitException('Tham số paths chỉ chứa chuỗi.');
                }
                $paths[] = $item;
            }
            $result = (new AddCommand($repo))->run(
                $paths,
                boolParam($body, 'all'),
                boolParam($body, 'update'),
            );
            sendJson(['ok' => true, 'add' => $result]);
            break;

        case '/api/commit':
            requireMethod('POST');
            $body = readJsonBody();
            $repo = resolveRepository($config, $runner, stringParam($body, 'cwd') ?? queryString('cwd'));
            $commit = (new CommitCommand($repo))->run(
                stringParam($body, 'message') ?? '',
                boolParam($body, 'amend'),
                boolParam($body, 'allowEmpty'),
                boolParam($body, 'all'),
            );
            sendJson(['ok' => true, 'commit' => $commit->toArray()]);
            break;

        case '/api/log':
            requireMethod('GET');
            $repo = resolveRepository($config, $runner);
            $entries = (new LogCommand($repo))->run(
                queryInt('limit', 20),
                queryInt('skip', 0),
                queryString('revision'),
                queryString('path'),
            );
            sendJson([
                'ok' => true,
                'commits' => array_map(
                    static fn (LogEntry $entry): array => $entry->toArray(),
                    $entries,
                ),
            ]);
            break;

        case '/api/diff':
            requireMethod('GET');
            $repo = resolveRepository($config, $runner);
            $diff = (new DiffCommand($repo))->run(
                queryString('mode') ?? 'worktree',
                queryString('from'),
                queryString('to'),
                queryString('path'),
            );
            sendJson(['ok' => true, 'diff' => $diff->toArray()]);
            break;

        case '/api/blame':
            requireMethod('GET');
            $file = queryString('file');
            if ($file === null) {
                throw new GitException('Thiếu tham số file.');
            }
            $repo = resolveRepository($config, $runner);
            $blame = (new BlameCommand($repo))->run(
                $file,
                queryIntOrNull('lineStart'),
                queryIntOrNull('lineEnd'),
                queryString('revision'),
            );
            sendJson([
                'ok' => true,
                'lines' => array_map(
                    static fn (BlameLine $line): array => $line->toArray(),
                    $blame,
                ),
            ]);
            break;
    }
} catch (GitException $ex) {
    if ($path === '/api/check') {
        sendJson(['ok' => false, 'error' => $ex->getMessage()], 500);
    } else {
        sendJson([
            'ok' => false,
            'error' => $ex->getMessage(),
            'exitCode' => $ex->exitCode,
            'stderr' => $ex->stderr !== '' ? $ex->stderr : null,
        ], 400);
    }
} catch (\Throwable $ex) {
    sendJson(['ok' => false, 'error' => 'Lỗi máy chủ: ' . $ex->getMessage()], 500);
}
