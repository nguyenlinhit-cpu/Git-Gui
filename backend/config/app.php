<?php
/**
 * Làm gì: Đọc cấu hình Git, nơi được phép mở và địa chỉ máy được phép gọi ứng dụng.
 */


declare(strict_types=1);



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
