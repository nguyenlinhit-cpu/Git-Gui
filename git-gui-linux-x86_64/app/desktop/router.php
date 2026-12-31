<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "cổng bảo vệ và điều phối" (router) dành riêng cho ứng dụng Desktop
 *   (Tauri) khi chạy máy chủ PHP nội bộ ở địa chỉ 127.0.0.1.
 *   Hãy tưởng tượng file này như người bảo vệ đứng trước cửa văn phòng:
 *   1. Chuẩn bị sẵn các công cụ đi kèm ứng dụng (như gh, zenity) để backend gọi được.
 *   2. Kiểm tra "thẻ ra vào bí mật" (token) trên mọi yêu cầu gọi API hoặc kiểm tra sẵn sàng,
 *      nhằm chặn các trang web hay phần mềm lạ trên máy gọi trộm API của Git GUI.
 *   3. Dùng ổ khóa tạm thời để ngăn hai thao tác ghi dữ liệu (ví dụ: hai lệnh commit/push)
 *      chạy đè lên nhau cùng lúc gây hỏng kho Git.
 *   4. Sau khi qua hết các lớp kiểm tra an toàn, chuyển yêu cầu vào router chính của backend.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được khởi chạy bởi: `src-tauri/src/php_server.rs` (thông qua lệnh `php -S ... desktop/router.php`).
 *   - Nhận header xác thực `X-Git-Gui-Desktop` được tự động gắn từ `src-tauri/src/session.js`
 *     và từ hàm kiểm tra sẵn sàng `PhpServer::ready()` trong `src-tauri/src/php_server.rs`.
 *   - Gọi tiếp tới: `backend/router.php` để xử lý nghiệp vụ thật sự (Git, GitHub, phân tích repo...).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   - Bước 1: Kiểm tra thư mục `runtime/bin` đi kèm gói Desktop; nếu tồn tại thì nối vào biến môi trường `PATH`.
 *   - Bước 2: Phân tích đường dẫn URL yêu cầu. Nếu là `/api/...` hoặc `/desktop-ready`:
 *             + So sánh an toàn header `X-Git-Gui-Desktop` với biến môi trường `GIT_GUI_DESKTOP_TOKEN`.
 *               Sai hoặc thiếu -> trả về lỗi HTTP 403 ngay lập tức.
 *             + Nếu là `/desktop-ready` -> trả về HTTP 204 (báo hiệu máy chủ PHP đã sẵn sàng).
 *             + Nếu là yêu cầu thay đổi dữ liệu (POST/PUT/PATCH/DELETE, trừ các endpoint chỉ đọc) ->
 *               mở và khóa tệp `.lock` trong thư mục tạm trước khi gọi `backend/router.php`, xong thì mở khóa.
 *   - Bước 3: Với các yêu cầu còn lại (trang HTML, JS, CSS, ảnh hoặc API chỉ đọc), chuyển thẳng
 *             sang `backend/router.php`.
 * ============================================================================
 */

/*
 * ----------------------------------------------------------------------------
 * PHẦN 1: BỔ SUNG THƯ MỤC CÔNG CỤ ĐI KÈM (runtime/bin) VÀO BIẾN MÔI TRƯỜNG PATH
 * - Chức năng: Giúp PHP tìm thấy các công cụ được đóng gói sẵn theo bản Desktop
 *              (như `zenity` để mở hộp thoại chọn thư mục, hoặc `gh` CLI).
 * - Đầu vào / Đầu ra: Đọc thư mục `../../runtime/bin` và biến môi trường `PATH`;
 *                     cập nhật `PATH` của tiến trình PHP hiện tại nếu chưa có đường dẫn này.
 * - Gọi đến đâu: Các hàm chuẩn PHP `dirname`, `is_dir`, `getenv`, `explode`, `putenv`.
 * - Cách hoạt động:
 *   Bước 1: Xác định đường dẫn tới `runtime/bin` nằm ngang hàng với thư mục `app`.
 *   Bước 2: Tách danh sách thư mục hiện có trong `PATH` theo dấu phân cách hệ điều hành (`:` hoặc `;`).
 *   Bước 3: Nếu `runtime/bin` chưa có trong danh sách thì thêm vào cuối (ưu tiên công cụ người dùng cài sẵn trước).
 * ----------------------------------------------------------------------------
 */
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

/*
 * ----------------------------------------------------------------------------
 * PHẦN 2: XÁC THỰC PHIÊN DESKTOP & KHÓA CHỐNG GHI ĐỒNG THỜI CHO CÁC ROUTE BẢO VỆ
 * - Chức năng:
 *     (a) Xác minh mọi lời gọi `/api/...` và `/desktop-ready` đều xuất phát từ chính cửa sổ Tauri.
 *     (b) Phản hồi nhanh cho bước kiểm tra khởi động `/desktop-ready`.
 *     (c) Đảm bảo tại một thời điểm chỉ có tối đa 1 thao tác ghi/thay đổi dữ liệu được chạy.
 * - Đầu vào / Đầu ra:
 *     + Đầu vào: `$_SERVER['REQUEST_URI']`, `$_SERVER['HTTP_X_GIT_GUI_DESKTOP']`,
 *                `$_SERVER['REQUEST_METHOD']`, biến môi trường `GIT_GUI_DESKTOP_TOKEN`.
 *     + Đầu ra: Trả JSON lỗi 403/409/500, mã 204 cho `/desktop-ready`, hoặc kết quả từ `backend/router.php`.
 * - Gọi đến đâu: `hash_equals`, `hash`, `fopen`, `flock`, `umask`, `backend/router.php`.
 * - Cách hoạt động:
 *   Bước 1: Lấy phần đường dẫn URL (bỏ query string). Nếu không phải `/api/` và không phải `/desktop-ready`
 *           thì bỏ qua khối bảo vệ này và đi thẳng xuống cuối file.
 *   Bước 2: Đối chiếu token bí mật bằng `hash_equals` (chống tấn công đo thời gian - timing attack).
 *   Bước 3: Nếu là `/desktop-ready` và token hợp lệ, trả mã 204 (No Content) để báo Tauri mở cửa sổ.
 *   Bước 4: Phân loại các endpoint POST chỉ đọc (chọn thư mục, phân tích, xem trước) để không cần khóa ghi.
 *   Bước 5: Với các thao tác ghi thật sự (POST/PUT/PATCH/DELETE), tạo/mở file khóa riêng trong thư mục tạm
 *           với quyền bảo mật chỉ chủ sở hữu đọc/ghi (`umask(0077)`), khóa độc quyền không chờ (`LOCK_EX | LOCK_NB`).
 *   Bước 6: Nếu đang bị khóa bởi thao tác khác -> trả mã 409 (Conflict); nếu lỗi hệ thống -> trả mã 500.
 *   Bước 7: Khi đã giữ khóa, gọi `backend/router.php` trong khối `try ... finally` để luôn nhả khóa và đóng file.
 * ----------------------------------------------------------------------------
 */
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
