<?php
/**
 * Làm gì: Hiển thị hộp xác nhận trước khi khôi phục tệp về bản lưu cũ.
 */
?>
  <dialog id="restore-dialog">
    <h3>Xác nhận khôi phục</h3>
    <p>Repo: <code id="rd-cwd"></code></p>
    <p>Phạm vi: <strong id="rd-scope"></strong></p>
    <p>Commit: <code id="rd-hash"></code></p>
    <ul id="rd-files" class="restore-tree" aria-label="Tệp sẽ khôi phục" hidden></ul>
    <div style="display:flex;gap:8px;justify-content:flex-end;">
      <button id="rd-cancel" class="btn" type="button">Huỷ</button>
      <button id="rd-confirm" class="btn btn-primary" type="button">Xác nhận</button>
    </div>
  </dialog>
