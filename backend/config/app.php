<?php

declare(strict_types=1);

// Cấu hình chung của ứng dụng.
return [
    // null = tìm `git` trong PATH.
    // Đường dẫn tương đối được tính từ thư mục gốc dự án.
    'git_path' => null,

    // Thời gian chờ tối đa (giây) cho mỗi lệnh git.
    'git_timeout' => 30,

    // API chỉ thao tác trong các thư mục được phép (mặc định: gốc dự án).
    // Ví dụ khi mount repo vào Docker: [dirname(__DIR__, 2), '/repo'].
    'allowed_roots' => [dirname(__DIR__, 2)],
];
