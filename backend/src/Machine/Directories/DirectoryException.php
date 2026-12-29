<?php

declare(strict_types=1);

namespace App\Machine\Directories;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Machine/Directories/DirectoryException.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Định nghĩa loại ngoại lệ riêng (`DirectoryException`) dùng để báo lỗi khi thao tác
 *   với thư mục trên máy tính gặp sự cố (ví dụ: thư mục không tồn tại, không có quyền đọc,
 *   hoặc đường dẫn nằm ngoài vùng được phép của `PathGuard`).
 *   Việc có một class lỗi riêng giúp `router.php` và `ApiController` phân biệt rõ đâu là
 *   lỗi liên quan tới thư mục để xử lý phù hợp (ví dụ: ở `/api/check`, vẫn trả thông tin Git
 *   dù thư mục người dùng chọn bị lỗi).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được ném ra bởi: `PathGuard::resolve()` và `DirectoryBrowser::list()`.
 *   - Được bắt lại bởi: `backend/router.php` (trả JSON lỗi mã 400 hoặc 500) và `ApiController`
 *     (trong `check()` và `resolveDownloadsDirectory()`).
 *   - Kế thừa trực tiếp từ: `\RuntimeException` dựng sẵn của PHP (không cần thêm phương thức riêng).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Kế thừa toàn bộ hành vi lưu thông báo lỗi của `\RuntimeException` và đóng vai trò
 *   "nhãn phân loại lỗi thư mục" cho hệ thống bắt lỗi tập trung.
 * ============================================================================
 */
final class DirectoryException extends \RuntimeException
{
}
