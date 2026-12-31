<?php
/*
 * ============================================================================
 * FILE: frontend/views/github/issues/index.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Là khung vỏ tổng cho toàn bộ khu vực "Issues & Labels" của một kho GitHub.
 *   Nó cung cấp nút quay lại kho, thanh chuyển đổi qua lại giữa 2 mục "Issues"
 *   và "Labels", vùng thông báo lỗi/thành công dùng chung, rồi nhúng 4 màn hình
 *   con (danh sách issue, trình soạn thảo issue, chi tiết issue, và quản lý nhãn).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng vào `#view-github` trong `frontend/views/shared/workspace.php`.
 *   - Nhúng 4 file view con: `list.php`, `editor.php`, `detail.php`, và `../labels/index.php`.
 *   - Được điều khiển bởi `issue-view.js`, `issue-detail.js`, `issue-editor.js`,
 *     `manage-labels.js` và trang trí bởi `frontend/public/github/issues/issues.css`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Mặc định ẩn (`hidden`); khi bấm nút "Issue" từ cột GitHub, khung này hiện
 *   ra và cho phép chuyển mượt giữa danh sách, soạn mới, xem chi tiết và nhãn.
 * ============================================================================
 */
?>
<?php /* Khung tổng Issues & Labels: nút quay lại, thanh chuyển mục, vùng thông báo và 4 màn hình con */ ?>
<section id="gh-issues-panel" class="gh-issues" hidden aria-labelledby="gh-issues-title">
  <button id="gh-issues-back-repo" class="btn" type="button">← Repository</button>
  <div class="gh-issues-heading"><h2 id="gh-issues-title">Issues</h2><span id="gh-issues-repo" class="muted"></span></div>
  <nav class="gh-issue-navigation" aria-label="Issue và label">
    <button id="gh-issues-nav" class="btn" type="button" aria-pressed="true">◉ Issues</button>
    <button id="gh-labels-nav" class="btn" type="button" aria-pressed="false">◇ Labels</button>
  </nav>
  <div id="gh-issues-error" class="msg-error" role="alert" hidden></div>
  <div id="gh-issues-result" class="msg-ok" role="status" hidden></div>
<?php /* Nhúng lần lượt 4 màn hình con: Danh sách issue, Tạo/sửa issue, Chi tiết issue và Quản lý Labels */ ?>
  <?php require __DIR__ . '/list.php'; ?>
  <?php require __DIR__ . '/editor.php'; ?>
  <?php require __DIR__ . '/detail.php'; ?>
  <?php require __DIR__ . '/../labels/index.php'; ?>
</section>
