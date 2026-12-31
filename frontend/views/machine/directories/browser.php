<?php
/**
 * Làm gì: Hiển thị hộp chọn thư mục trên máy và các nút di chuyển giữa thư mục.
 */
?>
  <dialog id="browser">
    <h3>Chọn thư mục</h3>
    <div id="browse-path" class="muted"></div>
    <div id="browse-error" class="msg-error" hidden></div>
    <ul id="browse-list" class="browse-list"></ul>
    <div style="display:flex;gap:8px;justify-content:flex-end;">
      <button id="browse-up" class="btn" type="button">Lên</button>
      <button id="browse-choose" class="btn btn-primary" type="button">Chọn</button>
      <button id="browse-close" class="btn" type="button">Đóng</button>
    </div>
  </dialog>
