<?php
/*
 * ============================================================================
 * FILE: frontend/views/github/labels/index.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Cung cấp giao diện quản lý nhãn (Labels) gắn cho các Issue trên GitHub:
 *   tìm kiếm nhãn, lọc theo trạng thái Active / Archived, sắp xếp A–Z / Z–A,
 *   cùng 2 hộp thoại bật lên: hộp thoại tạo/chỉnh sửa nhãn (có bảng chọn màu
 *   và bản xem trước trực tiếp) và hộp thoại xác nhận xóa nhãn.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng bởi `frontend/views/github/issues/index.php`.
 *   - Được điều khiển bởi `frontend/public/github/labels/manage-labels.js`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Panel `#gh-label-list-pane` mặc định ẩn và chỉ hiện khi người dùng bấm tab
 *   "◇ Labels" trong khu vực Issues; các thao tác tạo/sửa/xóa mở 2 thẻ `<dialog>`
 *   tương ứng ở cuối file.
 * ============================================================================
 */
?>
<?php /* Màn hình danh sách Labels: tìm kiếm, chuyển tab Active/Archived, sắp xếp và danh sách nhãn */ ?>
<div id="gh-label-list-pane" hidden>
  <div class="gh-issue-list-heading"><h3>Labels</h3><button id="gh-label-new" class="btn btn-commit" type="button" disabled>New label</button></div>
  <div class="toolbar gh-issue-search"><input id="gh-label-query" type="search" placeholder="Search all labels" aria-label="Tìm label"><button id="gh-label-refresh" class="btn" type="button">↻</button></div>
  <div class="gh-issue-box">
    <div class="gh-issue-box-bar"><button id="gh-label-active-tab" class="btn" type="button" aria-pressed="true">Active <span id="gh-label-active-count">0</span></button><button id="gh-label-archived-tab" class="btn" type="button" aria-pressed="false">Archived <span id="gh-label-archived-count">0</span></button><select id="gh-label-sort" aria-label="Sắp xếp label"><option value="name">Tên A–Z</option><option value="reverse">Tên Z–A</option></select></div>
    <div id="gh-label-status" class="gh-issue-empty muted" role="status"></div>
    <ul id="gh-label-list" class="gh-issue-rows"></ul>
  </div>
</div>
<?php /* Hộp thoại tạo mới hoặc chỉnh sửa nhãn (tên, mô tả, bộ chọn màu hex và tùy chọn lưu trữ Archived) */ ?>
<dialog id="gh-label-editor" aria-labelledby="gh-label-editor-title">
  <form id="gh-label-form" class="gh-form">
    <h3 id="gh-label-editor-title">New label</h3>
    <div id="gh-label-preview"></div>
    <label for="gh-label-name">Label name *</label><input id="gh-label-name" required maxlength="50" autocomplete="off">
    <label for="gh-label-description">Description</label><input id="gh-label-description" maxlength="100">
    <label for="gh-label-color">Color *</label><div class="gh-label-color-row"><input id="gh-label-color-picker" type="color" value="#0969da" aria-label="Chọn màu label"><input id="gh-label-color" required pattern="#?[0-9a-fA-F]{6}" value="0969da" aria-label="Mã màu hex"></div>
    <label><input id="gh-label-archived" type="checkbox"> Archived</label>
    <div id="gh-label-form-error" class="msg-error" role="alert" hidden></div>
    <div class="gh-issue-editor-actions"><button id="gh-label-cancel" class="btn" type="button">Cancel</button><button id="gh-label-save" class="btn btn-commit" type="submit">Save</button></div>
  </form>
</dialog>
<?php /* Hộp thoại xác nhận trước khi xóa vĩnh viễn một nhãn */ ?>
<dialog id="gh-label-delete-dialog" aria-labelledby="gh-label-delete-title"><form id="gh-label-delete-form" class="gh-form"><h3 id="gh-label-delete-title">Delete label</h3><p id="gh-label-delete-message"></p><div id="gh-label-delete-error" class="msg-error" role="alert" hidden></div><div class="gh-issue-editor-actions"><button id="gh-label-delete-cancel" class="btn" type="button">Cancel</button><button id="gh-label-delete-confirm" class="btn btn-danger" type="submit">Delete label</button></div></form></dialog>
