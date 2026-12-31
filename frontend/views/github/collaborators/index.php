<?php
/*
 * ============================================================================
 * FILE: frontend/views/github/collaborators/index.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Cung cấp giao diện quản lý cộng tác viên (Collaborators) của một kho GitHub:
 *   mời thêm người dùng mới theo GitHub username, lọc danh sách cộng tác viên
 *   hiện tại và các lời mời đang chờ chấp nhận (Pending invitations), cùng hộp
 *   thoại xác nhận trước khi gỡ quyền hoặc hủy lời mời.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng vào `#view-github` trong `frontend/views/shared/workspace.php`.
 *   - Được điều khiển bởi `frontend/public/github/collaborators/manage-collaborators.js`
 *     và trang trí bởi `frontend/public/github/collaborators/collaborators.css`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Panel `#gh-collaborators-panel` mặc định ẩn; khi người dùng chọn mục
 *   "Collaborators" trong menu "Manage ▾" của kho GitHub, panel hiện ra và tải
 *   danh sách thành viên + lời mời đang chờ.
 * ============================================================================
 */
?>
<?php /* Panel quản lý Collaborators: tiêu đề, form mời thành viên mới, thanh lọc và 2 danh sách (Thành viên & Lời mời chờ) */ ?>
<section id="gh-collaborators-panel" class="gh-collaborators" aria-labelledby="gh-collaborators-title" hidden>
  <div class="gh-collaborators-heading"><div><h2 id="gh-collaborators-title">Collaborators</h2><p id="gh-collaborators-repo" class="muted"></p></div><button id="gh-collaborators-back" class="btn" type="button">← Repository</button></div>
  <p id="gh-collaborators-error" class="msg-error" role="alert" hidden></p><p id="gh-collaborators-result" class="msg-ok" role="status" hidden></p>
  <p id="gh-collaborators-status" class="muted" role="status"></p>
<?php /* Form mời cộng tác viên mới với quyền Write */ ?>
  <form id="gh-collaborators-add-form" class="gh-collaborators-add">
    <label for="gh-collaborators-username">Thêm người vào repository</label>
    <div><input id="gh-collaborators-username" type="text" maxlength="100" placeholder="GitHub username" autocomplete="off" required disabled><button id="gh-collaborators-add" class="btn btn-primary" type="submit" disabled>Mời cộng tác viên</button></div>
    <p class="muted">Quyền Write. Tài khoản mới cần chấp nhận lời mời trước khi truy cập repo.</p>
  </form>
<?php /* Ô tìm kiếm lọc nhanh và danh sách cộng tác viên / lời mời đang chờ */ ?>
  <div class="gh-collaborators-toolbar"><input id="gh-collaborators-filter" type="search" placeholder="Tìm username hoặc quyền…" aria-label="Lọc Collaborators"><button id="gh-collaborators-refresh" class="btn" type="button">↻ Tải lại</button></div>
  <h3>Collaborators <span id="gh-collaborators-count" class="muted"></span></h3><ul id="gh-collaborators-members" class="gh-collaborators-list"></ul><p id="gh-collaborators-empty" class="muted" hidden>Không có cộng tác viên phù hợp.</p>
  <h3>Pending invitations <span id="gh-collaborators-invitations-count" class="muted"></span></h3><ul id="gh-collaborators-invitations" class="gh-collaborators-list"></ul><p id="gh-collaborators-invitations-empty" class="muted" hidden>Không có lời mời đang chờ phù hợp.</p>
  <p class="muted gh-collaborators-note">Gỡ collaborator chỉ gỡ quyền cấp trực tiếp tại repository này; quyền qua team hoặc tổ chức có thể vẫn còn.</p>
</section>
<?php /* Hộp thoại xác nhận trước khi gỡ cộng tác viên hoặc thu hồi lời mời */ ?>
<dialog id="gh-collaborators-confirm" aria-labelledby="gh-collaborators-confirm-title"><form id="gh-collaborators-confirm-form"><h3 id="gh-collaborators-confirm-title"></h3><p id="gh-collaborators-confirm-message"></p><p id="gh-collaborators-confirm-error" class="msg-error" role="alert" hidden></p><div class="gh-collaborators-actions"><button id="gh-collaborators-confirm-cancel" class="btn" type="button">Hủy</button><button id="gh-collaborators-confirm-submit" class="btn btn-danger" type="submit">Xác nhận</button></div></form></dialog>
