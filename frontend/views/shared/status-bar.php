<?php
/**
 * Làm gì: Hiển thị trạng thái thao tác và số tệp đã thay đổi hoặc được chọn để lưu.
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
