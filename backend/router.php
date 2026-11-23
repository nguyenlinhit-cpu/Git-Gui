<?php

declare(strict_types=1);

// Điểm vào của backend khi chạy bằng `php -S`: chỉ xử lý /api/*, còn lại trả cho frontend.
use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRunner;

$root = dirname(__DIR__);
require $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/api/check') {
    return false; // php -S sẽ phục vụ file tĩnh trong thư mục frontend
}

$config = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $locator = new GitLocator($config);
    $gitPath = $locator->locate();
    $cwd = getcwd() ?: '.';
    $isRepo = (new GitRunner($gitPath, (int) $config['git_timeout']))->isRepository($cwd);

    echo json_encode([
        'ok' => true,
        'gitPath' => $gitPath,
        'version' => $locator->version(),
        'cwd' => $cwd,
        'isRepository' => $isRepo,
    ], JSON_UNESCAPED_UNICODE);
} catch (GitException $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $ex->getMessage()], JSON_UNESCAPED_UNICODE);
}
