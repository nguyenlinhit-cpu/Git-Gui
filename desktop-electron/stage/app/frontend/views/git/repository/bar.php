<?php
/*
 * ============================================================================
 * FILE: frontend/views/git/repository/bar.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Hiển thị thanh công cụ trên cùng (Topbar) của ứng dụng, nơi người dùng nhập
 *   đường dẫn kho Git, bấm chọn thư mục, kiểm tra/mở kho, mở hộp thoại cấu hình
 *   Repo & Danh tính, và chuyển đổi chế độ giao diện Sáng/Tối.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng ở đầu `<body>` trong `frontend/public/index.php`.
 *   - Form `#pick`, ô `#cwd`, nút `#check-submit`, vùng `#check-error` được điều
 *     khiển bởi `open-repository.js`.
 *   - Nút `#browse-open` được điều khiển bởi `choose-folder.js`.
 *   - Nút `#open-meta` và `#toggle-theme` được điều khiển bởi `app.js`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Thanh trên cùng luôn cố định ở mép trên cửa sổ; bên dưới nó có 1 dải thông
 *   báo lỗi `#check-error` (mặc định ẩn) chỉ hiện ra khi mở kho thất bại.
 * ============================================================================
 */
?>
<?php /* Thanh công cụ đầu trang: Logo ứng dụng, form chọn/mở kho Git, nút Cấu hình Repo và nút đổi Sáng/Tối */ ?>
  <header class="topbar">
    <div class="brand"><span>⎇</span><span>Git GUI</span></div>
    <form id="pick" class="repo-form">
      <input id="cwd" class="repo-input" type="text" placeholder="Nhập đường dẫn repository...">
      <button id="browse-open" class="btn" type="button">Chọn thư mục...</button>
      <button id="check-submit" class="btn btn-primary" type="submit">Kiểm tra</button>
    </form>
    <button id="open-meta" class="btn" type="button">⚙ Cấu hình Repo</button>
    <button id="toggle-theme" class="btn" type="button">☀️ Light</button>
  </header>
<?php /* Khung thông báo lỗi khi kiểm tra/mở thư mục không hợp lệ */ ?>
  <div id="check-error" class="msg-error" style="margin:6px 12px 0;flex-shrink:0;" hidden></div>
