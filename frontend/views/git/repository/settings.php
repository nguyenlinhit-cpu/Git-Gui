<?php
/**
 * Làm gì: Hiển thị thông tin kho và nơi lưu tên, email người tạo bản lưu.
 */
?>
  <dialog id="repo-modal">
    <h3>Cấu hình Repository & Danh tính</h3>
    <p id="roots" class="muted"></p>
    <table id="info" class="code-table" hidden></table>
    <p id="modal-init-hint" class="warn-text" hidden>Thư mục hiện tại chưa phải repo Git.</p>
    <form id="identity" style="display:flex;flex-direction:column;gap:8px;margin-top:10px;">
      <input id="identity-name" class="repo-input" type="text" placeholder="user.name">
      <input id="identity-email" class="repo-input" type="email" placeholder="user.email">
      <div id="identity-badge" class="warn-text" hidden>Chưa cấu hình danh tính</div>
      <div id="identity-status" class="muted"></div>
      <div id="identity-error" class="msg-error" hidden></div>
      <div style="display:flex;gap:8px;justify-content:flex-end;">
        <button class="btn btn-primary" type="submit">Lưu danh tính</button>
        <button id="repo-modal-close" class="btn" type="button">Đóng</button>
      </div>
    </form>
  </dialog>
