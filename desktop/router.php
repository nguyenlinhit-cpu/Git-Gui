<?php

declare(strict_types=1);

$runtimeBin = dirname(__DIR__, 2) . '/runtime/bin';
if (is_dir($runtimeBin)) {
    $currentPath = getenv('PATH');
    $segments = is_string($currentPath) && $currentPath !== '' ? explode(PATH_SEPARATOR, $currentPath) : [];
    if (!in_array($runtimeBin, $segments, true)) {
        $segments[] = $runtimeBin;
        putenv('PATH=' . implode(PATH_SEPARATOR, $segments));
    }
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (is_string($path) && (str_starts_with($path, '/api/') || $path === '/desktop-ready')) {
    $expected = getenv('GIT_GUI_DESKTOP_TOKEN');
    $provided = $_SERVER['HTTP_X_GIT_GUI_DESKTOP'] ?? '';
    if ($expected === false || $expected === '' || !hash_equals($expected, $provided)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo '{"ok":false,"error":"Phiên desktop không hợp lệ."}';

        return true;
    }
    if ($path === '/desktop-ready') {
        http_response_code(204);

        return true;
    }
}

return require dirname(__DIR__) . '/backend/router.php';
