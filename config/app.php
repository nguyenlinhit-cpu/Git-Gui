<?php

declare(strict_types=1);

// Cấu hình chung của ứng dụng.
return [
    // null = tìm `git` trong PATH.
    // Đường dẫn tương đối được tính từ thư mục gốc dự án.
    'git_path' => null,

    // Thời gian chờ tối đa (giây) cho mỗi lệnh git.
    'git_timeout' => 30,
];
