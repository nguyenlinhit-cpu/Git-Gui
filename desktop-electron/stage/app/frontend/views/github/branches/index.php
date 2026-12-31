<?php
/*
 * ============================================================================
 * FILE: frontend/views/github/branches/index.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Cung cấp giao diện quản lý các nhánh (Branches) trên một kho GitHub trực
 *   tuyến: xem danh sách nhánh, lọc tìm nhánh, tạo nhánh mới, gộp nhánh (merge),
 *   cùng hộp thoại xác nhận cho các thao tác quan trọng (đổi tên, xóa, đặt nhánh mặc định).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng vào `#view-github` trong `frontend/views/shared/workspace.php`.
 *   - Được điều khiển bởi `frontend/public/github/branches/manage-branches.js`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Mặc định panel `#gh-branches-panel` ở trạng thái ẩn (`hidden`). Khi người
 *   dùng bấm nút "Branch" từ chi tiết kho GitHub, panel hiện ra kèm 2 form ẩn/hiện
 *   (Tạo nhánh & Gộp nhánh), danh sách nhánh và hộp thoại xác nhận `#gh-branch-dialog`.
 * ============================================================================
 */
?>
<?php /* Khối chính quản lý nhánh GitHub: thanh nút Tạo/Gộp/Tải lại, form tạo/gộp, ô lọc và danh sách nhánh */ ?>
<section id="gh-branches-panel" class="gh-branches" hidden aria-labelledby="gh-branches-title">
  <button id="gh-branches-back" class="btn" type="button">← Repository</button>
  <h2 id="gh-branches-title">Branches</h2>
  <p id="gh-branches-repo" class="muted"></p>
  <div class="toolbar gh-branches-toolbar">
    <button id="gh-branch-show-create" class="btn btn-primary" type="button" aria-expanded="false" aria-controls="gh-branch-create-form" disabled>Tạo nhánh</button>
    <button id="gh-branch-show-merge" class="btn" type="button" aria-expanded="false" aria-controls="gh-branch-merge-form" disabled>Gộp nhánh</button>
    <button id="gh-branches-refresh" class="btn" type="button">↻ Tải lại</button>
  </div>
<?php /* Form tạo nhánh mới từ một nhánh gốc sẵn có */ ?>
  <form id="gh-branch-create-form" class="gh-branch-form gh-form" hidden>
    <h3>Tạo nhánh mới</h3>
    <label for="gh-branch-new-name">Tên nhánh mới</label>
    <input id="gh-branch-new-name" required autocomplete="off" placeholder="feature/ten-nhanh">
    <label for="gh-branch-create-source">Tạo từ nhánh</label>
    <select id="gh-branch-create-source" required aria-label="Chọn nhánh gốc"></select>
    <button id="gh-branch-create-submit" class="btn btn-commit" type="submit">Tạo nhánh</button>
  </form>
<?php /* Form gộp thay đổi từ nhánh nguồn sang nhánh đích */ ?>
  <form id="gh-branch-merge-form" class="gh-branch-form gh-form" hidden>
    <h3>Gộp nhánh</h3>
    <label for="gh-branch-merge-source">Nhánh nguồn — lấy thay đổi từ</label>
    <select id="gh-branch-merge-source" required aria-label="Chọn nhánh nguồn để gộp"></select>
    <label for="gh-branch-merge-target">Nhánh đích — nhận thay đổi</label>
    <select id="gh-branch-merge-target" required aria-label="Chọn nhánh đích để gộp"></select>
    <p id="gh-branch-merge-direction" class="muted" role="status"></p>
    <button id="gh-branch-merge-submit" class="btn btn-commit" type="submit">Gộp nhánh…</button>
  </form>
  <div id="gh-branches-error" class="msg-error" role="alert" hidden></div>
  <div id="gh-branches-result" class="msg-ok" role="status" hidden></div>
<?php /* Thanh lọc tìm kiếm nhánh và danh sách tất cả các nhánh hiện có */ ?>
  <div class="toolbar gh-branches-toolbar">
    <input id="gh-branches-filter" type="search" aria-label="Tìm trong danh sách nhánh" placeholder="Tìm nhánh…">
    <span id="gh-branches-summary" class="muted" role="status"></span>
  </div>
  <ul id="gh-branches-list" class="gh-branches-list"></ul>
</section>

<?php /* Hộp thoại xác nhận thao tác trên nhánh (đổi tên nhánh, xóa nhánh, gộp nhánh, đổi nhánh mặc định) */ ?>
<dialog id="gh-branch-dialog" aria-labelledby="gh-branch-dialog-title">
  <form id="gh-branch-confirm-form" class="gh-form">
    <h3 id="gh-branch-dialog-title"></h3>
    <p id="gh-branch-dialog-message" style="white-space:pre-wrap;overflow-wrap:anywhere;"></p>
    <label id="gh-branch-rename-wrap" hidden>Tên mới<input id="gh-branch-rename-name" autocomplete="off"></label>
    <div id="gh-branch-dialog-error" class="msg-error" role="alert" hidden></div>
    <div class="gh-branch-dialog-actions">
      <button id="gh-branch-dialog-cancel" class="btn" type="button">Hủy</button>
      <button id="gh-branch-dialog-confirm" class="btn btn-primary" type="submit">Xác nhận</button>
    </div>
  </form>
</dialog>
