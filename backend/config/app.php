<?php

declare(strict_types=1);

/*
 * FILE CẤU HÌNH (các "nút chỉnh" của ứng dụng).
 *
 * Muốn đổi cách ứng dụng hoạt động mà không cần sửa code thì sửa ở đây, ví dụ:
 *   - git nằm ở đâu trên máy,
 *   - mỗi lệnh git được chạy tối đa bao lâu,
 *   - ứng dụng được phép mở những thư mục nào (để không ai đọc lung tung file trên máy bạn).
 *
 * File này chỉ trả về một danh sách "tên cài đặt => giá trị"; router.php đọc nó mỗi lần có yêu cầu.
 */

// Thư mục được phép thêm, lấy từ biến môi trường GIT_GUI_ALLOWED_ROOTS (đặt khi khởi động máy chủ).
// Nhiều thư mục thì ngăn cách bằng ':' (Linux/macOS) hoặc ';' (Windows).
// Đoạn này: cắt chuỗi đó thành danh sách, bỏ các phần rỗng.
$extraRoots = array_values(array_filter(
    explode(PATH_SEPARATOR, (string) getenv('GIT_GUI_ALLOWED_ROOTS')),
    static fn (string $dir): bool => trim($dir) !== '',
));

// Cấu hình chung của ứng dụng.
return [
    // Vị trí chương trình git. null = tự tìm (giống như gõ `git` trong terminal).
    // Nếu ghi đường dẫn tương đối (vd. 'tools/git') thì tính từ thư mục gốc dự án.
    'git_path' => null,
    'bundled_git_path' => getenv('GIT_GUI_BUNDLED_GIT') ?: null,

    // Mỗi lệnh git được chạy tối đa bao nhiêu giây. Quá thời gian thì bị dừng, để ứng dụng không bị "đơ".
    'git_timeout' => 30,

    // Vị trí chương trình gh (GitHub CLI). null = tự tìm trong PATH.
    'gh_path' => null,

    // Mỗi lệnh gh được chạy tối đa bao nhiêu giây.
    'gh_timeout' => 30,

    // API chỉ thao tác trong các thư mục được phép.
    // Mặc định: gốc dự án + thư mục home của người dùng (chọn được repo ở bất kỳ đâu trong home).
    // Thêm thư mục khác bằng GIT_GUI_ALLOWED_ROOTS (ví dụ '/' để mở toàn máy, hoặc 'D:\' trên Windows).
    'allowed_roots' => array_values(array_filter([
        dirname(__DIR__, 2),
        getenv('HOME') ?: getenv('USERPROFILE') ?: null,
        ...$extraRoots,
    ])),

    // Chỉ nhận yêu cầu gửi tới các "tên máy" này (tức là chính máy bạn).
    // Mục đích: một trang web lạ trên Internet không thể lén điều khiển ứng dụng (kiểu tấn công "DNS rebinding").
    'allowed_hosts' => ['localhost', '127.0.0.1', '[::1]'],
];
