<?php
/**
 * Làm gì: Ghép các phần danh sách, tạo, sửa và xem chi tiết công việc trên GitHub.
 * Dùng đến:
 * - frontend/views/github/issues/list.php: ghép phần giao diện này.
 * - frontend/views/github/issues/editor.php: ghép phần giao diện này.
 * - frontend/views/github/issues/detail.php: ghép phần giao diện này.
 * - frontend/views/github/labels/index.php: ghép phần giao diện này.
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
