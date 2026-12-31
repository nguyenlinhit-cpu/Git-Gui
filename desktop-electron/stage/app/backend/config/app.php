<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/config/app.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "bảng công tắc cấu hình" của phần máy chủ (backend) ứng dụng Git GUI.
 *   Thay vì phải đi lục lọi sửa mã nguồn mỗi khi muốn thay đổi cài đặt, toàn bộ
 *   các thông số quan trọng đều được gom vào một chỗ tại đây, ví dụ:
 *     - Chương trình `git` nằm ở đâu trên máy.
 *     - Mỗi lệnh `git` được phép chạy tối đa bao nhiêu giây trước khi bị ngắt.
 *     - Ứng dụng được phép mở những thư mục gốc nào (hàng rào bảo vệ dữ liệu).
 *     - Chỉ những địa chỉ máy chủ (host) nào mới được phép gọi vào backend.
 *     - Mã ứng dụng GitHub OAuth (Client ID) để đăng nhập qua trình duyệt.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi bởi: `backend/router.php` (nạp bằng lệnh `require` mỗi khi có yêu cầu API),
 *     và các bộ kiểm thử (test) khi cần cấu hình mẫu.
 *   - Gọi tới: Các hàm dựng sẵn của PHP như `getenv()` (đọc biến môi trường hệ điều hành),
 *     `explode()`, `array_filter()`, `array_values()`, `dirname()`.
 *   - Dữ liệu trả về của file này sẽ được truyền cho `RequestGuard`, `PathGuard::fromConfig()`,
 *     `GitLocator`, `GitRunner`, và `AuthenticateGitHub`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Đọc biến môi trường `GIT_GUI_ALLOWED_ROOTS` (nếu người dùng/script khởi động có đặt),
 *      tách chuỗi thành danh sách các thư mục bổ sung và loại bỏ phần rỗng.
 *   2. Tạo và trả về (return) một mảng kết hợp (`tên cài đặt => giá trị`) gồm đầy đủ
 *      6 khóa cấu hình: `git_path`, `bundled_git_path`, `git_timeout`, `allowed_roots`,
 *      `allowed_hosts`, và `github_client_id`.
 * ============================================================================
 */

// Bước 1: Đọc danh sách thư mục được phép bổ sung từ biến môi trường GIT_GUI_ALLOWED_ROOTS.
// Nhiều thư mục được ngăn cách bằng dấu ':' (Linux/macOS) hoặc ';' (Windows) theo hằng số PATH_SEPARATOR.
// Cắt chuỗi thành mảng, sau đó lọc bỏ các mục trống hoặc chỉ toàn khoảng trắng và đánh lại chỉ số từ 0.
$extraRoots = array_values(array_filter(
    explode(PATH_SEPARATOR, (string) getenv('GIT_GUI_ALLOWED_ROOTS')),
    static fn (string $dir): bool => trim($dir) !== '',
));

// Bước 2: Trả về bảng cấu hình chung cho toàn bộ ứng dụng backend.
return [
    // Vị trí chương trình git. null = tự tìm trên hệ thống (giống như gõ `git` trong terminal).
    // Nếu ghi đường dẫn tương đối (vd. 'tools/git') thì GitLocator sẽ tính từ thư mục gốc dự án.
    'git_path' => null,
    // Đường dẫn tới bản Git đi kèm (portable/bundled) nếu có cấu hình qua biến môi trường GIT_GUI_BUNDLED_GIT.
    'bundled_git_path' => getenv('GIT_GUI_BUNDLED_GIT') ?: null,

    // Thời gian chờ tối đa (tính bằng giây) cho mỗi lệnh git. Quá thời gian này lệnh sẽ bị dừng để tránh treo app.
    'git_timeout' => 30,

    // Danh sách các thư mục gốc mà API được phép thao tác (PathGuard dùng để kiểm soát bảo mật).
    // Mặc định gồm: thư mục gốc của chính dự án này + thư mục cá nhân (HOME trên Linux/macOS hoặc USERPROFILE trên Windows)
    // + các thư mục bổ sung từ GIT_GUI_ALLOWED_ROOTS. array_filter giúp loại bỏ giá trị null/rỗng.
    'allowed_roots' => array_values(array_filter([
        dirname(__DIR__, 2),
        getenv('HOME') ?: getenv('USERPROFILE') ?: null,
        ...$extraRoots,
    ])),

    // Danh sách tên máy (Host header) được phép gửi yêu cầu tới backend (chỉ chấp nhận máy cục bộ).
    // Mục đích: ngăn trang web lạ trên Internet lợi dụng kỹ thuật "DNS rebinding" để điều khiển Git trên máy bạn.
    'allowed_hosts' => ['localhost', '127.0.0.1', '[::1]'],

    // Client ID của GitHub OAuth App (đã bật Device Flow) để hỗ trợ đăng nhập GitHub qua trình duyệt.
    'github_client_id' => getenv('GITHUB_CLIENT_ID') ?: null,
];
