<?php
/**
 * Làm gì: Bảo vệ kết nối giữa cửa sổ desktop và phần xử lý trên máy, đồng thời tránh hai thao tác ghi chạy cùng lúc.
 */


declare(strict_types=1);




$runtimeBin = dirname(__DIR__, 2) . '/runtime/bin';
if (is_dir($runtimeBin)) {
    $currentPath = getenv('PATH');
    // Tách PATH hiện tại thành mảng các thư mục; nếu rỗng thì dùng mảng trống.
    $segments = is_string($currentPath) && $currentPath !== '' ? explode(PATH_SEPARATOR, $currentPath) : [];
    // Chỉ nối thêm khi chưa tồn tại để tránh lặp vô ích trên mỗi request.
    if (!in_array($runtimeBin, $segments, true)) {
        $segments[] = $runtimeBin;
        putenv('PATH=' . implode(PATH_SEPARATOR, $segments));
    }
}


$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (is_string($path) && (str_starts_with($path, '/api/') || $path === '/desktop-ready')) {
    $expected = getenv('GIT_GUI_DESKTOP_TOKEN');
    $provided = $_SERVER['HTTP_X_GIT_GUI_DESKTOP'] ?? '';
    // Kiểm tra token bắt buộc phải tồn tại và khớp tuyệt đối (so sánh thời gian hằng số).
    if ($expected === false || $expected === '' || !hash_equals($expected, $provided)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo '{"ok":false,"error":"Phiên desktop không hợp lệ."}';

        return true;
    }
    // Endpoint sức khỏe dùng riêng cho `PhpServer::ready()` kiểm tra máy chủ PHP đã khởi động xong chưa.
    if ($path === '/desktop-ready') {
        http_response_code(204);

        return true;
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    // Danh sách các API dùng phương thức POST nhưng chỉ đọc/xem trước, không làm thay đổi kho Git hay dữ liệu.
    $readOnlyPost = $method === 'POST' && in_array($path, [
        '/api/pick-folder', '/api/analysis/analyze', '/api/analysis/export',
        '/api/github/issues/preview', '/api/github/push-preview',
    ], true);
    // Nếu là thao tác có khả năng ghi/thay đổi dữ liệu thì phải xin khóa độc quyền trước khi xử lý.
    if (!$readOnlyPost && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        // Đặt umask 0077 để file khóa mới tạo chỉ có người dùng hiện tại được truy cập (quyền 0600).
        $previousMask = umask(0077);
        // Tên file khóa gắn với mã băm SHA-256 của token phiên hiện tại để tách biệt giữa các phiên chạy;
        // cờ 'ce' = mở hoặc tạo file không cắt cụt nội dung (c) + tự đóng khi gọi tiến trình con (e / O_CLOEXEC).
        $mutationLock = @fopen(sys_get_temp_dir() . '/git-gui-desktop-' . hash('sha256', $expected) . '.lock', 'ce');
        umask($previousMask);
        if ($mutationLock === false) {
            error_log('Git GUI: không mở được khóa ghi desktop trong thư mục tạm.');
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Không tạo được khóa thao tác. Hãy kiểm tra quyền ghi thư mục tạm.']);
            return true;
        }
        // Khóa độc quyền chế độ không chờ (LOCK_NB): nếu có yêu cầu ghi khác đang giữ khóa thì báo ngay ($wouldBlock = true).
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
            // Chuyển yêu cầu vào router chính của backend trong lúc đang giữ khóa an toàn.
            return require dirname(__DIR__) . '/backend/router.php';
        } finally {
            // Dù xử lý thành công hay ném ngoại lệ, luôn mở khóa và đóng tay cầm file để tránh treo khóa.
            flock($mutationLock, LOCK_UN);
            fclose($mutationLock);
        }
    }
}

/*
 * ----------------------------------------------------------------------------
 * PHẦN 3: CHUYỂN TIẾP CÁC YÊU CẦU CÒN LẠI SANG BACKEND ROUTER CHÍNH
 * - Chức năng: Chuyển toàn bộ yêu cầu tĩnh (HTML/CSS/JS/ảnh) và các API chỉ đọc
 *              đã xác thực xong sang `backend/router.php` xử lý.
 * ----------------------------------------------------------------------------
 */
return require dirname(__DIR__) . '/backend/router.php';
