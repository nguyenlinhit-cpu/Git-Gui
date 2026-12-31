<?php
/**
 * Làm gì: Ghép các hộp thoại dùng chung để chọn thư mục, cấu hình kho và xác nhận khôi phục.
 * Dùng đến:
 * - frontend/views/git/repository/settings.php: ghép phần giao diện này.
 * - frontend/views/machine/directories/browser.php: ghép phần giao diện này.
 * - frontend/views/git/files/confirm-restore.php: ghép phần giao diện này.
 */

?>
<?php /* Hộp thoại 1: Cấu hình Repository & Danh tính Git (tên, email, thông tin phiên bản Git) */ ?>
<?php require __DIR__ . '/../git/repository/settings.php'; ?>

<?php /* Hộp thoại 2: Trình duyệt thư mục trên web (dự phòng khi máy chủ không mở được hộp thoại OS) */ ?>
<?php require __DIR__ . '/../machine/directories/browser.php'; ?>

<?php /* Hộp thoại 3: Xác nhận khôi phục dữ liệu về một commit cũ (hiển thị lại repo, phạm vi, hash và danh sách tệp) */ ?>
<?php require __DIR__ . '/../git/files/confirm-restore.php'; ?>

<?php /* Hộp thoại 4: Hiển thị đầy đủ nội dung chi tiết/lỗi nhiều dòng từ thanh trạng thái dưới cùng */ ?>
  <dialog id="status-detail-dialog">
    <h3>Chi tiết trạng thái</h3>
    <pre id="status-detail-text" class="diff-output"></pre>
    <div style="display:flex;justify-content:flex-end;margin-top:8px;">
      <button id="status-detail-close" class="btn" type="button">Đóng</button>
    </div>
  </dialog>
