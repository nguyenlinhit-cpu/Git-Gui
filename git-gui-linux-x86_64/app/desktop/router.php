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
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $readOnlyPost = $method === 'POST' && in_array($path, [
        '/api/pick-folder', '/api/analysis/analyze', '/api/analysis/export',
        '/api/github/issues/preview', '/api/github/push-preview',
    ], true);
    if (!$readOnlyPost && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        $previousMask = umask(0077);
        $mutationLock = @fopen(sys_get_temp_dir() . '/git-gui-desktop-' . hash('sha256', $expected) . '.lock', 'ce');
        umask($previousMask);
        if ($mutationLock === false) {
            error_log('Git GUI: không mở được khóa ghi desktop trong thư mục tạm.');
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Không tạo được khóa thao tác. Hãy kiểm tra quyền ghi thư mục tạm.']);
            return true;
        }
        if (!flock($mutationLock, LOCK_EX | LOCK_NB, $wouldBlock)) {
            fclose($mutationLock);
            if (!$wouldBlock) error_log('Git GUI: không khóa được thao tác ghi desktop.');
            http_response_code($wouldBlock ? 409 : 500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $wouldBlock
                ? 'Đang có thao tác thay đổi dữ liệu chạy. Hãy chờ hoàn tất rồi thử lại.'
                : 'Không khóa được thao tác ghi. Hãy kiểm tra thư mục tạm.']);
            return true;
        }
        try {
            return require dirname(__DIR__) . '/backend/router.php';
        } finally {
            flock($mutationLock, LOCK_UN);
            fclose($mutationLock);
        }
    }
}

return require dirname(__DIR__) . '/backend/router.php';
