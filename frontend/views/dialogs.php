<?php
/*
 * ============================================================================
 * FILE: frontend/views/dialogs.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Chứa 4 hộp thoại bật lên (`<dialog>`) dùng chung trong toàn bộ ứng dụng:
 *   1. `#repo-modal`: Xem thông tin Git/kho hiện tại và cấu hình tên/email (`user.name`, `user.email`).
 *   2. `#browser`: Trình duyệt thư mục trên giao diện web (dùng khi không mở được hộp thoại hệ điều hành).
 *   3. `#restore-dialog`: Hộp thoại xác nhận lần cuối trước khi khôi phục tệp/repo về commit cũ.
 *   4. `#status-detail-dialog`: Hộp thoại xem toàn văn thông báo/lỗi dài từ thanh trạng thái dưới cùng.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng bởi `frontend/public/index.php`.
 *   - Các hộp thoại được điều khiển bởi: `app.js` (mở/đóng & bấm nền tối),
 *     `open-repository.js` (`#repo-modal`, `#identity`), `choose-folder.js` (`#browser`),
 *     và `restore-files.js` (`#restore-dialog`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Các thẻ `<dialog>` mặc định ẩn; khi JavaScript gọi `.showModal()`, hộp thoại
 *   hiện nổi ở giữa màn hình với lớp nền tối mờ phía sau.
 * ============================================================================
 */
?>
<?php /* Hộp thoại 1: Cấu hình Repository & Danh tính Git (tên, email, thông tin phiên bản Git) */ ?>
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

<?php /* Hộp thoại 2: Trình duyệt thư mục trên web (dự phòng khi máy chủ không mở được hộp thoại OS) */ ?>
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

<?php /* Hộp thoại 3: Xác nhận khôi phục dữ liệu về một commit cũ (hiển thị lại repo, phạm vi, hash và danh sách tệp) */ ?>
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

<?php /* Hộp thoại 4: Hiển thị đầy đủ nội dung chi tiết/lỗi nhiều dòng từ thanh trạng thái dưới cùng */ ?>
  <dialog id="status-detail-dialog">
    <h3>Chi tiết trạng thái</h3>
    <pre id="status-detail-text" class="diff-output"></pre>
    <div style="display:flex;justify-content:flex-end;margin-top:8px;">
      <button id="status-detail-close" class="btn" type="button">Đóng</button>
    </div>
  </dialog>
