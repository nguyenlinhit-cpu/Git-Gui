<?php
/*
 * ============================================================================
 * FILE: frontend/views/shared/status-bar.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Hiển thị thanh trạng thái mỏng ở mép dưới cùng của ứng dụng (Status Bar).
 *   Bên trái báo trạng thái hoạt động hiện tại (xanh: sẵn sàng/thành công, vàng:
 *   đang xử lý, đỏ: có lỗi) kèm nút "Chi tiết" khi có thông báo dài; bên phải
 *   hiển thị nhanh đường dẫn kho đang mở, nhánh hiện tại và số tệp thay đổi/đã stage.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng bởi `frontend/public/index.php`.
 *   - Bên trái (`#status-dot`, `#status-text`, `#status-detail-btn`) được cập nhật
 *     bởi `setStatus()` trong `app.js`.
 *   - Bên phải (`#status-repo`, `#status-branch`, `#status-changes`, `#status-staged`)
 *     được cập nhật bởi `open-repository.js` và `manage-changes.js`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Cố định ở đáy màn hình, liên tục phản ánh phản hồi của mọi thao tác Git và GitHub.
 * ============================================================================
 */
?>
<?php /* Thanh trạng thái dưới cùng: bên trái báo tiến trình/lỗi, bên phải tóm tắt kho và số tệp thay đổi */ ?>
  <footer class="statusbar">
    <span id="status-dot" class="status-dot"></span>
    <span id="status-text">Sẵn sàng.</span>
    <button id="status-detail-btn" class="row-act" type="button" hidden>Chi tiết</button>
    <div class="status-right">
      <span id="status-repo"></span>
      <span id="status-branch"></span>
      <span id="status-changes">0 tệp thay đổi</span>
      <span id="status-staged">0 đã stage</span>
    </div>
  </footer>
